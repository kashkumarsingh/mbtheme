<?php
/**
 * Webhook Service for Custom Quote Form plugins
 * 
 * Handles webhook delivery with retry logic and error handling
 */

if (!defined('ABSPATH')) {
    exit;
}

class CQF_Webhook_Service {
    
    /**
     * Send form submission to webhook URL
     * 
     * @param array $payload Webhook payload data
     * @param string $webhook_url Webhook URL
     * @param string $api_key Optional API key for authentication
     * @return array Response data
     * @throws \RuntimeException If webhook fails after all retries
     */
    public static function send($payload, $webhook_url, $api_key = '') {
        if (empty($webhook_url)) {
            throw new \RuntimeException('Webhook URL is empty');
        }
        
        // Validate URL
        if (!filter_var($webhook_url, FILTER_VALIDATE_URL)) {
            throw new \RuntimeException('Invalid webhook URL format');
        }
        
        // Use retry utility for exponential backoff
        return CQF_Retry_Utility::retry_with_backoff(
            function() use ($webhook_url, $payload, $api_key) {
                return self::dispatch($webhook_url, $payload, $api_key);
            },
            'webhook'
        );
    }
    
    /**
     * Dispatch webhook HTTP request
     * 
     * @param string $webhook_url Webhook URL
     * @param array $payload JSON payload
     * @param string $api_key Optional API key for authentication
     * @return array Response data
     * @throws \RuntimeException If request fails
     */
    private static function dispatch($webhook_url, $payload, $api_key = '') {
        $headers = [
            'Content-Type' => 'application/json',
        ];
        
        // Add API key header if provided (for Make.com and similar services)
        if (!empty($api_key)) {
            $headers['x-make-apikey'] = $api_key;
        }
        
        $response = wp_remote_post($webhook_url, [
            'timeout' => 10,
            'headers' => $headers,
            'body' => wp_json_encode($payload),
            'data_format' => 'body',
        ]);

        if (is_wp_error($response)) {
            $error_message = $response->get_error_message();
            error_log('CQF Webhook: Request failed: ' . $error_message);
            throw new \RuntimeException('Webhook request failed: ' . $error_message);
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        // Consider 2xx status codes as success
        if ($status_code >= 200 && $status_code < 300) {
            error_log('CQF Webhook: Sent successfully (HTTP ' . $status_code . ')');
            return ['success' => true, 'status_code' => $status_code, 'body' => $body];
        } else {
            error_log('CQF Webhook: Error status: HTTP ' . $status_code);
            error_log('CQF Webhook: Response body: ' . $body);
            throw new \RuntimeException('Webhook returned error status: HTTP ' . $status_code, $status_code);
        }
    }
    
    /**
     * Split a full name into first name(s) and surname.
     * Surname is the last word; with a single word it is used as the surname
     * (Commusoft requires a surname) and first name is left empty.
     *
     * @param string $full_name Full name
     * @return array [first_name, surname]
     */
    private static function split_name($full_name) {
        $full_name = trim(preg_replace('/\s+/', ' ', (string) $full_name));
        if ($full_name === '') {
            return ['', ''];
        }
        $pos = strrpos($full_name, ' ');
        if ($pos === false) {
            return ['', $full_name];
        }
        return [substr($full_name, 0, $pos), substr($full_name, $pos + 1)];
    }

    /**
     * UK mobile without the country code or leading zero (e.g. 7590937772).
     * For systems like Commusoft that add the +44 themselves.
     * Non-UK numbers are returned unchanged (international format).
     *
     * @param string $international Number in international format (e.g. +447590937772)
     * @return string
     */
    private static function national_mobile($international) {
        $international = (string) $international;
        if (strpos($international, '+44') === 0) {
            return ltrim(substr($international, 3), '0');
        }
        return $international;
    }

    // Service area: straight-line radius around Green Street, E7 8JT.
    const BASE_LATITUDE  = 51.541721;
    const BASE_LONGITUDE = 0.032416;
    const RADIUS_MILES   = 80;
    // Postcode areas also served even though they are outside the radius (B = Birmingham).
    const EXTRA_POSTCODE_AREAS = ['B'];

    /**
     * Check whether a customer's postcode is inside the service area.
     * 'unknown' (no postcode, not found, lookup down) is never treated as
     * outside, so that a lead is not lost.
     *
     * @param string $postcode Postcode field
     * @param string $address  Address text, searched if the postcode field is empty
     * @return array ['in_service_area' => yes|no|unknown, 'distance_miles' => int|string]
     */
    private static function service_area($postcode, $address = '') {
        $unknown = ['in_service_area' => 'unknown', 'distance_miles' => ''];
        $pattern = '/\b([A-Z]{1,2}[0-9][A-Z0-9]?)\s*([0-9][A-Z]{2})\b/i';

        if (!preg_match($pattern, (string) $postcode, $m) && !preg_match($pattern, (string) $address, $m)) {
            return $unknown;
        }

        preg_match('/^[A-Z]+/', strtoupper($m[1]), $area);
        $extra_area = in_array($area[0], self::EXTRA_POSTCODE_AREAS, true);
        if ($extra_area) {
            // Covered whether or not the distance lookup below works.
            $unknown['in_service_area'] = 'yes';
        }

        $response = wp_remote_get('https://api.postcodes.io/postcodes/' . rawurlencode(strtoupper($m[1] . $m[2])), ['timeout' => 4]);
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return $unknown;
        }

        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (!isset($data['result']['latitude'], $data['result']['longitude'])) {
            return $unknown;
        }

        $miles = self::miles_from_base((float) $data['result']['latitude'], (float) $data['result']['longitude']);

        return [
            'in_service_area' => ($extra_area || $miles <= self::RADIUS_MILES) ? 'yes' : 'no',
            'distance_miles'  => (int) round($miles),
        ];
    }

    /** Great-circle (haversine) distance from the base, in miles. */
    private static function miles_from_base($latitude, $longitude) {
        $d_lat = deg2rad($latitude - self::BASE_LATITUDE);
        $d_lon = deg2rad($longitude - self::BASE_LONGITUDE);
        $a = pow(sin($d_lat / 2), 2)
            + cos(deg2rad(self::BASE_LATITUDE)) * cos(deg2rad($latitude)) * pow(sin($d_lon / 2), 2);

        return 3958.8 * 2 * asin(min(1, sqrt($a)));
    }

    /**
     * Build webhook payload for quote form wizard.
     * Flat structure so Zapier gets the same top-level keys as the homepage form.
     *
     * @param array $formData Form submission data
     * @param int|false $submission_id Database submission ID
     * @return array Webhook payload
     */
    public static function build_wizard_payload($formData, $submission_id = null) {
        $site_name = $formData['site_name'] ?? get_bloginfo('name');
        $site_url  = $formData['site_url'] ?? get_site_url();
        $address   = ! empty( $formData['street'] ) ? trim( $formData['street'] . ' ' . ( $formData['postcode'] ?? '' ) ) : ( $formData['postcode'] ?? '' );
        list( $first_name, $surname ) = self::split_name( $formData['full_name'] ?? '' );
        $area = self::service_area( $formData['postcode'] ?? '', $formData['street'] ?? '' );

        return [
            'site'                   => $site_name,
            'site_url'               => $site_url,
            'submitted_at_utc'       => $formData['submitted_at_utc'] ?? current_time('mysql', true),
            'service_type'           => $formData['service_type'] ?? '',
            'full_name'              => $formData['full_name'] ?? '',
            'first_name'             => $first_name,
            'surname'                => $surname,
            'email'                  => $formData['email'] ?? '',
            'mobile'                 => $formData['mobile'] ?? '',
            'mobile_international'   => $formData['mobile_international'] ?? '',
            'mobile_national'        => self::national_mobile( $formData['mobile_international'] ?? '' ),
            'mobile_whatsapp_url'    => $formData['mobile_whatsapp_url'] ?? '',
            'postal_code'            => $formData['postcode'] ?? '',
            'in_service_area'        => $area['in_service_area'],
            'distance_miles'         => $area['distance_miles'],
            'address'                => $address,
            'address_line_1'         => $formData['street'] ?? '',
            'utm_source'             => '', // wizard doesn't collect utm_source by default
            'querystring'            => isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : '',
            'form_type'              => 'quote-form-wizard',
            'submission_id'          => $submission_id ?: null,
            // 'yes' when the visitor arrived from the homepage form (already sent as its own webhook)
            'from_homepage'          => ! empty( $formData['from_homepage'] ) ? 'yes' : 'no',
            'homepage_submission_id' => $formData['homepage_submission_id'] ?? '',
            'owner_type'             => $formData['owner_type'] ?? '',
            'hear_about_us'          => $formData['hear_about_us'] ?? '',
            'boiler_age'             => $formData['boiler_age'] ?? '',
            'boiler_working'         => $formData['boiler_working'] ?? '',
            'fuel_type'              => $formData['fuel_type'] ?? '',
            'existing_boiler'        => $formData['existing_boiler'] ?? '',
            'desired_boiler'         => $formData['desired_boiler'] ?? '',
            'property_type'          => $formData['property_type'] ?? '',
            'bedrooms'               => $formData['bedrooms'] ?? '',
            'bath_tubs'              => $formData['bath_tubs'] ?? '',
            'showers'                => $formData['showers'] ?? '',
            'occupants'              => $formData['occupants'] ?? '',
            // Installation / location fields
            'current_boiler_location' => $formData['current_boiler_location'] ?? '',
            'new_boiler_location'     => $formData['new_boiler_location'] ?? '',
            'flue_exit'               => $formData['flue_exit'] ?? '',
            'flue_height'             => $formData['flue_height'] ?? '',
            'flue_distance'           => $formData['flue_distance'] ?? '',
            'flue_structure'          => $formData['flue_structure'] ?? '',
            'flue_window_distance'    => $formData['flue_window_distance'] ?? '',
            'meter_distance'          => $formData['meter_distance'] ?? '',
            'radiators'               => $formData['radiators'] ?? '',
        ];
    }
    
    /**
     * Build webhook payload for regular quote form (homepage contact).
     * Flat structure so Zapier and other webhooks get top-level keys like before.
     *
     * @param array $formData Form submission data
     * @param int|false $submission_id Database submission ID
     * @return array Webhook payload
     */
    public static function build_regular_payload($formData, $submission_id = null) {
        $site_name = $formData['site_name'] ?? get_bloginfo('name');
        $site_url  = $formData['site_url'] ?? get_site_url();
        list( $first_name, $surname ) = self::split_name( $formData['cust_fullname'] ?? '' );
        $area = self::service_area( $formData['cust_pin'] ?? '', $formData['cust_address'] ?? '' );

        return [
            'site'                   => $site_name,
            'site_url'               => $site_url,
            'submitted_at_utc'       => current_time('mysql', true),
            'service_type'           => $formData['service_type'] ?? '',
            'full_name'              => $formData['cust_fullname'] ?? '',
            'first_name'             => $first_name,
            'surname'                => $surname,
            'email'                  => $formData['cust_email'] ?? '',
            'mobile'                 => $formData['cust_mobile'] ?? '',
            'mobile_international'   => $formData['cust_mobile_international'] ?? '',
            'mobile_national'        => self::national_mobile( $formData['cust_mobile_international'] ?? '' ),
            'mobile_whatsapp_url'    => $formData['cust_mobile_whatsapp_url'] ?? '',
            'postal_code'            => $formData['cust_pin'] ?? '',
            'in_service_area'        => $area['in_service_area'],
            'distance_miles'         => $area['distance_miles'],
            'address'                => $formData['cust_address'] ?? '',
            'address_line_1'         => $formData['cust_address'] ?? '',
            'utm_source'             => $formData['utm_source'] ?? '',
            'querystring'            => isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : '',
            'form_type'              => 'quote-form',
            'submission_id'          => $submission_id ?: null,
        ];
    }
}


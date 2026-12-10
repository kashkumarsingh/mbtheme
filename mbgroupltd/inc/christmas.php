<?php
/**
 * Christmas decoration for the home page: falling snow and a string of lights
 * under the header. Switches itself off after 6 January.
 *
 * To turn it off earlier, delete the require_once line for this file in
 * functions.php, or add: add_filter('mbgroupltd_christmas_active', '__return_false');
 */

if (!defined('ABSPATH')) {
    exit;
}

function mbgroupltd_christmas_active() {
    $now   = current_time('timestamp');
    $month = (int) gmdate('n', $now);
    // Active 1 December to 6 January (London time).
    $in_season = ($month === 12) || ($month === 1 && (int) gmdate('j', $now) <= 6);

    return (bool) apply_filters('mbgroupltd_christmas_active', $in_season && is_front_page());
}

add_action('wp_enqueue_scripts', static function () {
    if (!mbgroupltd_christmas_active()) {
        return;
    }
    $dir = get_template_directory();
    $uri = get_template_directory_uri();
    wp_enqueue_style('mbgroupltd-christmas', $uri . '/assets/css/christmas.css', ['mbgroupltd-dc-base'], filemtime($dir . '/assets/css/christmas.css'));
    wp_enqueue_script('mbgroupltd-christmas', $uri . '/assets/js/christmas.js', [], filemtime($dir . '/assets/js/christmas.js'), true);
}, 30);

add_filter('body_class', static function ($classes) {
    if (mbgroupltd_christmas_active()) {
        $classes[] = 'has-christmas';
    }
    return $classes;
});

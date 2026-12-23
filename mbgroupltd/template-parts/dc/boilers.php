<?php // Fixed-price boiler products. Args: title, sub (both have defaults).
$dc_boilers_title = isset($args['title']) && $args['title'] !== '' ? $args['title'] : 'Fixed-price boilers, installed';
$dc_boilers_sub = isset($args['sub']) && $args['sub'] !== '' ? $args['sub'] : 'Every price includes Gas Safe installation, a magnetic filter, a wireless thermostat and both safety certificates. Final quote confirmed after survey.';
?>
<section class="dc-boilers">
    <div class="dc-container">
    <h2><?php echo esc_html($dc_boilers_title); ?></h2>
    <p class="dc-sub muted"><?php echo esc_html($dc_boilers_sub); ?></p>
    <div class="dc-cards-4">
        <?php
        $dc_quote = esc_url(home_url('/quote/'));
        $dc_boilers = [
            ['boiler-bosch-greenstar.png', 'Worcester Bosch &bull; Combi', 'Greenstar', [25, 30], '7-year guarantee', '&pound;1,890&ndash;&pound;2,450'],
            ['vaillant-ecotec-plus.webp', 'Vaillant &bull; Combi', 'ecoTEC Plus', [26, 32, 36, 40], '7, 10 or 12-year guarantee', '&pound;2,460&ndash;&pound;3,250'],
            ['boiler-glowworm-energy.png', 'Glow-worm &bull; Combi', 'Energy Combi', [25, 30, 35], '7-year guarantee', '&pound;1,875&ndash;&pound;2,580'],
            ['boiler-ariston-one.png', 'Ariston &bull; Combi', 'ONE Combi', [24, 30], '5-year guarantee', '&pound;1,680&ndash;&pound;2,370'],
            ['vaillant-ecofit-pure.png', 'Vaillant &bull; Combi', 'ecoFIT pure', [25, 30, 35], '', '&pound;2,460&ndash;&pound;3,250'],
            ['vaillant-ecotec-pro.webp', 'Vaillant &bull; Combi', 'ecoTEC pro', [24, 28, 30], '', '&pound;2,460&ndash;&pound;3,250'],
        ];
        foreach ($dc_boilers as $dc_b) :
        ?>
        <div class="dc-card dc-boiler">
            <img src="<?php echo esc_url(mbgroupltd_image($dc_b[0])); ?>" alt="<?php echo esc_attr(strip_tags($dc_b[2])); ?>" loading="lazy" decoding="async">
            <div class="dc-boiler__brand"><?php echo wp_kses_post($dc_b[1]); ?></div>
            <h3><?php echo esc_html($dc_b[2]); ?></h3>
            <ul class="dc-boiler__tags" aria-label="Available outputs">
                <?php foreach ($dc_b[3] as $dc_kw) : ?>
                <li class="dc-boiler__tag"><?php echo esc_html($dc_kw); ?> kW</li>
                <?php endforeach; ?>
            </ul>
            <?php if ($dc_b[4] !== '') : ?>
            <div class="dc-boiler__tags"><span class="dc-boiler__tag dc-boiler__tag--guarantee"><?php echo esc_html($dc_b[4]); ?></span></div>
            <?php endif; ?>
            <div class="dc-boiler__price"><strong><?php echo wp_kses_post($dc_b[5]); ?>*</strong><span>fully fitted</span></div>
            <a class="dc-btn" href="<?php echo $dc_quote; ?>">Get this price</a>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="dc-boilers__note">*All prices exclude VAT. Prices vary depending on the boiler model.</p>
    </div>
</section>

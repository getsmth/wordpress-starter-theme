<?php
/**
 * Block: Partners Marquee
 *
 * The logos are rendered twice in the track so a 50%-translate CSS animation
 * loops seamlessly. main.css handles the animation; data-speed/mono are
 * style hooks the project's stylesheet maps to keyframes / filter.
 */
defined('ABSPATH') || exit;

$eyebrow    = wps_field('eyebrow');
$title      = wps_field('title');
$monochrome = (bool) wps_field('monochrome', false, false);
$speed      = wps_field('speed', false, 'normal');
$logos      = wps_field('logos', false, []);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-marquee marquee';
if ($monochrome) {
    $class .= ' is-monochrome';
}
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="<?php echo esc_attr($class); ?>" data-speed="<?php echo esc_attr($speed); ?>">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="marquee__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="marquee__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>
    </div>

    <?php if (!empty($logos) && is_array($logos)) : ?>
        <div class="marquee__viewport">
            <ul class="marquee__track">
                <?php
                // Render twice so the translate loop is seamless. Pass 0 is the
                // accessible copy (logo alts announced once); pass 1 is the visual
                // duplicate and is hidden from assistive tech to avoid double reads.
                for ($pass = 0; $pass < 2; $pass++) :
                    foreach ($logos as $logo) :
                        $url = is_array($logo) ? ($logo['url'] ?? '') : '';
                        $alt = is_array($logo) ? ($logo['alt'] ?? '') : '';
                        if (!$url) {
                            continue;
                        }
                ?>
                    <li class="marquee__cell"<?php echo $pass === 1 ? ' aria-hidden="true"' : ''; ?>>
                        <img src="<?php echo esc_url($url); ?>" alt="<?php echo esc_attr($alt); ?>" loading="lazy" decoding="async">
                    </li>
                <?php
                    endforeach;
                endfor;
                ?>
            </ul>
        </div>
    <?php endif; ?>
</section>

<?php
/**
 * Block: Before / After Slider
 *
 * Uses a native <input type="range"> as the comparison handle so the block
 * is keyboard-navigable + works without JS. main.js progressively enhances
 * with drag and click-anywhere behaviour.
 */
defined('ABSPATH') || exit;

$eyebrow = wps_field('eyebrow');
$title   = wps_field('title');
$layout  = wps_field('layout',  false, 'grid');
$initial = (int) wps_field('initial', false, 50);
$items   = wps_field('items',   false, []);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-before-after before-after before-after--' . sanitize_html_class($layout);
// Per-item range/aria ids need a unique base even when no anchor is set, so two
// anchor-less sliders on one page can't collide — fall back to ACF's instance id.
$uid    = $anchor !== '' ? $anchor : sanitize_html_class((string) ($block['id'] ?? uniqid('ba')));
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="<?php echo esc_attr($class); ?>">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="before-after__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="before-after__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>

        <?php if (!empty($items) && is_array($items)) : ?>
            <ul class="before-after__list">
                <?php foreach ($items as $i => $item) :
                    $before = $item['before'] ?? [];
                    $after  = $item['after'] ?? [];
                    if (!is_array($before) || !is_array($after)) {
                        continue;
                    }
                    $slider_id = 'ba-' . $uid . '-' . $i;
                ?>
                    <li class="before-after__item">
                        <figure
                            id="<?php echo esc_attr($slider_id); ?>-img"
                            class="before-after__compare"
                            data-before-after
                            style="--ba-pos: <?php echo esc_attr((string) $initial); ?>%"
                        >
                            <img class="before-after__img before-after__img--after"  src="<?php echo esc_url($after['url'] ?? ''); ?>"  alt="<?php echo esc_attr($after['alt']  ?? 'After'); ?>"  loading="lazy" decoding="async">
                            <div class="before-after__before-wrap" aria-hidden="true">
                                <img class="before-after__img before-after__img--before" src="<?php echo esc_url($before['url'] ?? ''); ?>" alt="<?php echo esc_attr($before['alt'] ?? 'Before'); ?>" loading="lazy" decoding="async">
                            </div>
                            <input
                                type="range"
                                class="before-after__handle"
                                id="<?php echo esc_attr($slider_id); ?>"
                                min="0" max="100" value="<?php echo esc_attr((string) $initial); ?>"
                                aria-label="<?php esc_attr_e('Drag to compare before and after', 'wp-starter'); ?>"
                                aria-controls="<?php echo esc_attr($slider_id); ?>-img"
                            >
                            <span class="before-after__label before-after__label--before"><?php esc_html_e('Before', 'wp-starter'); ?></span>
                            <span class="before-after__label before-after__label--after"><?php esc_html_e('After', 'wp-starter'); ?></span>
                            <?php if (!empty($item['label'])) : ?>
                                <figcaption class="before-after__caption">
                                    <strong><?php echo esc_html($item['label']); ?></strong>
                                    <?php if (!empty($item['description'])) : ?>
                                        <span><?php echo esc_html($item['description']); ?></span>
                                    <?php endif; ?>
                                </figcaption>
                            <?php endif; ?>
                        </figure>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

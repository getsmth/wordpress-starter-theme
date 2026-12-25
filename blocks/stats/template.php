<?php
/**
 * Block: Stats
 */
defined('ABSPATH') || exit;

$eyebrow   = wps_field('eyebrow');
$title     = wps_field('title');
$items     = wps_field('items', false, []);
$cta_label = wps_field('cta_label');
$cta_url   = wps_field('cta_url');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-stats stats">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="stats__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="stats__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>

        <?php if (!empty($items) && is_array($items)) : ?>
            <ul class="stats__grid">
                <?php foreach ($items as $item) : ?>
                    <li class="stats__item">
                        <span class="stats__value">
                            <span class="stats__number" data-count-to="<?php echo esc_attr((string) ($item['number'] ?? '0')); ?>">0</span><?php if (!empty($item['suffix'])) : ?><span class="stats__suffix"><?php echo esc_html($item['suffix']); ?></span><?php endif; ?>
                        </span>
                        <span class="stats__label"><?php echo esc_html($item['label'] ?? ''); ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($cta_label && $cta_url) : ?>
            <p class="stats__cta">
                <a class="btn btn-ghost" href="<?php echo esc_url($cta_url); ?>"><?php echo esc_html($cta_label); ?></a>
            </p>
        <?php endif; ?>
    </div>
</section>

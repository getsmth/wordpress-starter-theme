<?php
/**
 * Block: Accordion
 *
 * Uses native <details>/<summary> — accessible, keyboard-navigable,
 * works without JS. main.js progressively enhances with single-open behaviour
 * if the block sets data-accordion="single".
 */
defined('ABSPATH') || exit;

$eyebrow    = wps_field('eyebrow');
$title      = wps_field('title');
$items      = wps_field('items', false, []);
$first_open = (bool) wps_field('first_open', false, true);

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-accordion accordion" data-accordion="single">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="accordion__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="accordion__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>

        <?php if (!empty($items) && is_array($items)) : ?>
            <ul class="accordion__list">
                <?php foreach ($items as $i => $item) :
                    $open = ($first_open && $i === 0) ? ' open' : '';
                ?>
                    <li class="accordion__item">
                        <details class="accordion__details"<?php echo $open; ?>>
                            <summary class="accordion__summary">
                                <span class="accordion__q"><?php echo esc_html($item['question'] ?? ''); ?></span>
                                <span class="accordion__icon" aria-hidden="true">+</span>
                            </summary>
                            <div class="accordion__body">
                                <?php echo wp_kses_post($item['answer'] ?? ''); ?>
                            </div>
                        </details>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>
</section>

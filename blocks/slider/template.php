<?php
/**
 * Block: Slider (Swiper)
 *
 * Emits the [data-wps-swiper] markup the shared initialiser (src/js/slider.js,
 * dynamically loaded by src/main.js) picks up — so Swiper is bundled, code-split,
 * and only downloads on pages that actually have a slider.
 */
defined('ABSPATH') || exit;

$eyebrow  = wps_field('eyebrow');
$title    = wps_field('title');
$images   = wps_field('images', false, []);
$effect   = wps_field('effect', false, 'creative');
$loop     = (bool) wps_field('loop', false, true);
$autoplay = (int) wps_field('autoplay', false, 0);

if (empty($images) || !is_array($images)) {
    if (!empty($block['is_preview'])) {
        echo '<p class="block-slider__empty">' . esc_html__('Add slides to the slider.', 'wp-starter') . '</p>';
    }
    return;
}

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$effect = in_array($effect, ['slide', 'creative'], true) ? $effect : 'creative';
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-slider-section">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="block-slider__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="block-slider__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>

        <div class="block-slider"
             data-wps-swiper
             data-effect="<?php echo esc_attr($effect); ?>"
             data-loop="<?php echo $loop ? 'true' : 'false'; ?>"
             <?php echo $autoplay > 0 ? 'data-autoplay="' . esc_attr((string) $autoplay) . '"' : ''; ?>>
            <div class="swiper">
                <div class="swiper-wrapper">
                    <?php
                    foreach ($images as $image) :
                        $id = (int) ($image['ID'] ?? 0);
                        if (!$id) {
                            continue;
                        }
                        ?>
                        <div class="swiper-slide">
                            <?php
                            echo wp_get_attachment_image($id, 'large', false, [ // phpcs:ignore WordPress.Security.EscapeOutput
                                'alt'      => (string) ($image['alt'] ?? ''),
                                'loading'  => 'lazy',
                                'decoding' => 'async',
                            ]);
                            ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="block-slider__controls">
                <button type="button" class="block-slider__btn swiper-prev" aria-label="<?php esc_attr_e('Previous slide', 'wp-starter'); ?>">&#8249;</button>
                <div class="swiper-pagination"></div>
                <button type="button" class="block-slider__btn swiper-next" aria-label="<?php esc_attr_e('Next slide', 'wp-starter'); ?>">&#8250;</button>
            </div>
        </div>
    </div>
</section>

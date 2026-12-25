<?php
/**
 * Block: Gallery
 *
 * Responsive masonry grid of ACF gallery images. With the lightbox enabled,
 * each tile links to the full image and opens in a fullscreen Swiper overlay
 * (the shared bundled Swiper — see src/js/slider.js, wired by view.js).
 */
defined('ABSPATH') || exit;

$eyebrow  = wps_field('eyebrow');
$title    = wps_field('title');
$images   = wps_field('images', false, []);
$lightbox = (bool) wps_field('lightbox', false, true);

if (empty($images) || !is_array($images)) {
    if (!empty($block['is_preview'])) {
        echo '<p class="block-gallery__empty">' . esc_html__('Add images to the gallery.', 'wp-starter') . '</p>';
    }
    return;
}

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-gallery' . ($lightbox ? ' block-gallery--lightbox' : '');
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="<?php echo esc_attr($class); ?>">
    <div class="container">
        <?php if ($eyebrow || $title) : ?>
            <header class="block-gallery__header">
                <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
                <?php if ($title) : ?><h2 class="block-gallery__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
            </header>
        <?php endif; ?>

        <ul class="block-gallery__grid" data-gallery<?php echo $lightbox ? ' data-lightbox="1"' : ''; ?>>
            <?php
            $n = 0;
            foreach ($images as $image) :
                $id = (int) ($image['ID'] ?? 0);
                if (!$id) {
                    continue;
                }
                $n++;
                $full = (string) ($image['url'] ?? '');
                $alt  = (string) ($image['alt'] ?? '');
                $img  = wp_get_attachment_image($id, 'large', false, [
                    'alt'      => $alt,
                    'loading'  => 'lazy',
                    'decoding' => 'async',
                ]);
                ?>
                <li class="block-gallery__item">
                    <figure>
                        <?php if ($lightbox) : ?>
                            <a href="<?php echo esc_url($full); ?>"
                               class="block-gallery__link"
                               data-full="<?php echo esc_url($full); ?>"
                               data-alt="<?php echo esc_attr($alt); ?>"
                               aria-label="<?php printf(/* translators: %d is the image's position in the gallery. */ esc_attr__('Open image %d', 'wp-starter'), $n); ?>">
                                <?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput — wp_get_attachment_image is safe ?>
                            </a>
                        <?php else : ?>
                            <?php echo $img; // phpcs:ignore WordPress.Security.EscapeOutput ?>
                        <?php endif; ?>
                    </figure>
                </li>
            <?php endforeach; ?>
        </ul>
    </div>
</section>

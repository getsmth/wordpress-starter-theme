<?php
/**
 * Section background layer (image or short video) shared across blocks.
 * CLS-safe: absolutely positioned inside a relative section, never resizes it.
 * Theme-aware: overlay variants are pure CSS classes — style them per project
 * in blocks/section/style.scss.
 *
 * Render at the top of a <section class="has-wps-section-bg">.
 *
 * Args:
 *   image          — URL of the desktop bg image (jpg/png/webp)
 *   image_mobile   — URL of a narrower variant (optional, for srcset)
 *   video          — URL of MP4 bg video (optional; takes precedence over image)
 *   video_webm     — URL of WebM fallback (optional)
 *   poster         — Poster URL for the video
 *   overlay        — 'subtle' | 'medium' | 'strong' (default: medium)
 *   position       — 'center' | 'top' | 'bottom' (default: center)
 *   alt            — alt text (default: '' = decorative)
 *
 * @param array<string,mixed> $args
 */
function wps_section_bg(array $args = []): string {
    $image        = (string) ($args['image']        ?? '');
    $image_mobile = (string) ($args['image_mobile'] ?? '');
    $video        = (string) ($args['video']        ?? '');
    $video_webm   = (string) ($args['video_webm']   ?? '');
    $poster       = (string) ($args['poster']       ?? '');
    $overlay      = in_array($args['overlay']  ?? 'medium', ['subtle', 'medium', 'strong'], true) ? $args['overlay']  : 'medium';
    $position     = in_array($args['position'] ?? 'center', ['center', 'top', 'bottom'],   true) ? $args['position'] : 'center';
    $alt          = (string) ($args['alt'] ?? '');

    if (!$image && !$video) return '';

    $classes = ['wps-section-bg', 'wps-section-bg--overlay-' . $overlay, 'wps-section-bg--pos-' . $position];
    if ($video) $classes[] = 'wps-section-bg--has-video';

    ob_start(); ?>
    <div class="<?= esc_attr(implode(' ', $classes)) ?>" aria-hidden="true">
        <?php if ($video) : ?>
            <video class="wps-section-bg__media wps-section-bg__video"
                   <?php if ($poster) : ?>poster="<?= esc_url($poster) ?>"<?php endif; ?>
                   muted loop playsinline preload="none"
                   data-wps-bg-video="1">
                <?php if ($video_webm) : ?>
                    <source data-src="<?= esc_url($video_webm) ?>" type="video/webm">
                <?php endif; ?>
                <source data-src="<?= esc_url($video) ?>" type="video/mp4">
            </video>
        <?php elseif ($image) : ?>
            <img class="wps-section-bg__media wps-section-bg__image"
                 src="<?= esc_url($image) ?>"
                 <?php if ($image_mobile) : ?>
                 srcset="<?= esc_url($image_mobile) ?> 768w, <?= esc_url($image) ?> 1920w"
                 sizes="100vw"
                 <?php endif; ?>
                 alt="<?= esc_attr($alt) ?>"
                 loading="lazy" decoding="async">
        <?php endif; ?>
        <div class="wps-section-bg__overlay"></div>
    </div>
    <?php
    return (string) ob_get_clean();
}

<?php
/**
 * Template Name: Media
 * Template Post Type: page
 *
 * A single-page demo of the theme's MEDIA elements & layouts — responsive
 * figures, a masonry gallery, a dependency-free slider/carousel, a 16:9 embed
 * wrapper, and a media-object. Static showcase (SVG placeholders stand in for
 * real images), so it renders with no content/ACF and mirrors the patterns the
 * gallery/slider blocks produce.
 *
 * Use it: create a Page and pick "Media" under Page Attributes → Template, or
 * let the demo auto-provisioner create /media (see inc/theme-setup.php).
 * Styles: src/scss/media.scss · slider behaviour: src/main.js (wpsMediaSlider).
 */
defined('ABSPATH') || exit;

/**
 * Inline SVG placeholder so the demo is self-contained (no binaries, no external
 * requests, no missing-image gaps). Shows the aspect + a label.
 */
function wps_media_ph(string $label, int $w = 4, int $h = 3, int $hue = 215): string {
    $h2 = ($hue + 40) % 360;
    return '<svg class="media-ph" viewBox="0 0 ' . ($w * 100) . ' ' . ($h * 100) . '" role="img" aria-label="' . esc_attr($label) . '" preserveAspectRatio="xMidYMid slice" xmlns="http://www.w3.org/2000/svg">'
        . '<defs><linearGradient id="g' . $hue . '" x1="0" y1="0" x2="1" y2="1">'
        . '<stop offset="0" stop-color="hsl(' . $hue . ' 55% 58%)"/>'
        . '<stop offset="1" stop-color="hsl(' . $h2 . ' 60% 42%)"/>'
        . '</linearGradient></defs>'
        . '<rect width="100%" height="100%" fill="url(#g' . $hue . ')"/>'
        . '<text x="50%" y="50%" fill="rgba(255,255,255,.85)" font-family="system-ui,sans-serif" font-size="' . max(28, $w * 9) . '" font-weight="700" text-anchor="middle" dominant-baseline="middle">' . esc_html($label) . '</text>'
        . '</svg>';
}

get_header(); ?>

<main id="main" class="wps-media">
    <header class="media-hero">
        <div class="container container-narrow">
            <span class="eyebrow">Demo · Media</span>
            <h1><?php echo esc_html(get_the_title()) ?: 'Media'; ?></h1>
            <p class="media-lead">Responsive images, galleries, sliders, embeds and media-objects — the building blocks for media-rich pages, on the theme's tokens. Placeholders stand in for real images.</p>
            <nav class="media-toc" aria-label="Media sections">
                <a href="#figure">Figure</a>
                <a href="#gallery">Gallery</a>
                <a href="#slider">Slider</a>
                <a href="#embed">Embed</a>
                <a href="#object">Media + text</a>
            </nav>
        </div>
    </header>

    <div class="container">

        <!-- ===== Responsive figure ===== -->
        <section id="figure" class="media-section">
            <h2 class="media-section__title">Responsive image &amp; figure</h2>
            <p class="media-note">A full-width <code>&lt;figure&gt;</code> with rounded corners, a fixed aspect ratio (no layout shift) and a caption.</p>
            <figure class="media-figure">
                <?php echo wps_media_ph('21 : 9', 21, 9, 210); // phpcs:ignore — trusted inline SVG ?>
                <figcaption>A wide cover image with a descriptive caption. Aspect ratio is locked to avoid CLS.</figcaption>
            </figure>
        </section>

        <!-- ===== Gallery (masonry) ===== -->
        <section id="gallery" class="media-section">
            <h2 class="media-section__title">Gallery</h2>
            <p class="media-note">A responsive masonry grid (3 columns; 2 on mobile) where the 5th item spans wider — the <code>acf/gallery</code> pattern, lightbox-ready.</p>
            <ul class="media-gallery">
                <?php
                $hues = [210, 250, 175, 320, 30, 140, 280, 95];
                for ($i = 1; $i <= 8; $i++) :
                    ?>
                    <li class="media-gallery__item">
                        <figure>
                            <a href="#" aria-label="<?php printf(esc_attr__('Open image %d', 'wp-starter'), $i); ?>">
                                <?php echo wps_media_ph('IMG ' . $i, 4, 3, $hues[$i - 1]); // phpcs:ignore ?>
                            </a>
                        </figure>
                    </li>
                <?php endfor; ?>
            </ul>
        </section>

        <!-- ===== Slider / carousel ===== -->
        <section id="slider" class="media-section">
            <h2 class="media-section__title">Slider</h2>
            <p class="media-note">A <a href="https://swiperjs.com/" rel="noopener">Swiper</a> carousel — bundled with the theme (not CDN) and code-split so it only loads on pages with a slider. The <code>acf/slider</code> pattern.</p>
            <div class="media-slider" data-wps-swiper data-effect="creative" data-loop="true">
                <div class="swiper">
                    <div class="swiper-wrapper">
                        <?php
                        $slides = [['Slide 1', 200], ['Slide 2', 260], ['Slide 3', 320], ['Slide 4', 20], ['Slide 5', 110]];
                        foreach ($slides as [$label, $hue]) :
                            ?>
                            <div class="swiper-slide"><?php echo wps_media_ph($label, 16, 9, $hue); // phpcs:ignore ?></div>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="media-slider__controls">
                    <button type="button" class="media-slider__btn swiper-prev" aria-label="<?php esc_attr_e('Previous slide', 'wp-starter'); ?>">&#8249;</button>
                    <div class="swiper-pagination"></div>
                    <button type="button" class="media-slider__btn swiper-next" aria-label="<?php esc_attr_e('Next slide', 'wp-starter'); ?>">&#8250;</button>
                </div>
            </div>
        </section>

        <!-- ===== Embed ===== -->
        <section id="embed" class="media-section">
            <h2 class="media-section__title">Embed</h2>
            <p class="media-note">A responsive 16:9 wrapper for an <code>&lt;iframe&gt;</code> (video / map) — fluid width, locked ratio. Drop a real embed inside <code>.media-embed</code>.</p>
            <div class="media-embed" role="img" aria-label="Responsive 16:9 embed placeholder">
                <div class="media-embed__placeholder">
                    <span class="media-embed__play" aria-hidden="true">&#9658;</span>
                    <span>16 : 9 embed wrapper</span>
                </div>
            </div>
        </section>

        <!-- ===== Media object ===== -->
        <section id="object" class="media-section">
            <h2 class="media-section__title">Media + text</h2>
            <p class="media-note">A two-column media-object: media on one side, copy on the other. Stacks on mobile.</p>
            <div class="media-object">
                <div class="media-object__media"><?php echo wps_media_ph('4 : 3', 4, 3, 265); // phpcs:ignore ?></div>
                <div class="media-object__body">
                    <span class="eyebrow">Pairing</span>
                    <h3>Image alongside copy</h3>
                    <p>Use the media-object for feature rows, team members, or product highlights. The media keeps its aspect ratio while the text column flexes. Reverse the order per row with <code>.media-object--reverse</code>.</p>
                    <a href="#" class="btn btn-ghost">A call to action</a>
                </div>
            </div>
            <div class="media-object media-object--reverse">
                <div class="media-object__media"><?php echo wps_media_ph('4 : 3', 4, 3, 150); // phpcs:ignore ?></div>
                <div class="media-object__body">
                    <span class="eyebrow">Reversed</span>
                    <h3>Media on the other side</h3>
                    <p>The same component flipped — alternate rows down a page for rhythm without new markup.</p>
                </div>
            </div>
        </section>

    </div>
</main>

<?php get_footer();

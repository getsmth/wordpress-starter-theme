<?php
/**
 * Block: News Carousel
 *
 * Renders latest posts of a configurable post type, plus a trailing "More" card.
 * The horizontal scroll/snap is pure CSS — projects can swap in a JS library
 * (Swiper, Splide) by upgrading the markup, but the no-JS version always works.
 */
defined('ABSPATH') || exit;

$eyebrow   = wps_field('eyebrow');
$title     = wps_field('title');
$post_type = wps_field('post_type', false, 'post');
$count     = max(1, min(12, (int) wps_field('count', false, 4)));
$cta_label = wps_field('cta_label');
$cta_url   = wps_field('cta_url');

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';

$query = new WP_Query([
    'post_type'      => $post_type,
    'posts_per_page' => $count,
    'post_status'    => 'publish',
    'no_found_rows'  => true,
]);
?>
<section <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>" <?php endif; ?>class="block-news news-carousel">
    <div class="container">
        <header class="news-carousel__header">
            <?php if ($eyebrow) : ?><p class="eyebrow"><?php echo esc_html($eyebrow); ?></p><?php endif; ?>
            <?php if ($title) : ?><h2 class="news-carousel__title"><?php echo esc_html($title); ?></h2><?php endif; ?>
        </header>

        <?php if ($query->have_posts()) : ?>
            <div class="news-carousel__viewport" data-carousel="news">
                <ul class="news-carousel__track">
                    <?php while ($query->have_posts()) : $query->the_post(); ?>
                        <li class="news-carousel__card">
                            <a class="news-card" href="<?php the_permalink(); ?>">
                                <?php if (has_post_thumbnail()) : ?>
                                    <span class="news-card__thumb"><?php the_post_thumbnail('card', ['loading' => 'lazy', 'decoding' => 'async']); ?></span>
                                <?php endif; ?>
                                <span class="news-card__date">
                                    <time datetime="<?php echo esc_attr((string) get_the_date('c')); ?>"><?php echo esc_html((string) get_the_date()); ?></time>
                                </span>
                                <span class="news-card__title"><?php the_title(); ?></span>
                                <span class="news-card__excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 18)); ?></span>
                            </a>
                        </li>
                    <?php endwhile; ?>

                    <?php if ($cta_label && $cta_url) : ?>
                        <li class="news-carousel__card news-carousel__card--more">
                            <a class="news-card news-card--more" href="<?php echo esc_url($cta_url); ?>">
                                <span class="news-card__more-label"><?php echo esc_html($cta_label); ?></span>
                            </a>
                        </li>
                    <?php endif; ?>
                </ul>
            </div>
        <?php endif; wp_reset_postdata(); ?>
    </div>
</section>

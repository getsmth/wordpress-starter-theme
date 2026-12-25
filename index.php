<?php
/**
 * Default index — used for the blog listing and as the ultimate fallback
 * when no more-specific template matches in the WordPress template hierarchy.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="archive">
    <div class="container">
        <header class="archive-header">
            <h1><?php is_home() ? single_post_title() : the_archive_title(); ?></h1>
            <?php if (is_home() || is_archive()) {
                the_archive_description('<p class="archive-description">', '</p>');
            } ?>
        </header>

        <?php if (have_posts()) : ?>
            <div class="grid-auto">
                <?php while (have_posts()) : the_post(); ?>
                    <article <?php post_class('card'); ?>>
                        <?php if (has_post_thumbnail()) : ?>
                            <a class="card-thumb" href="<?php the_permalink(); ?>">
                                <?php the_post_thumbnail('card', ['loading' => 'lazy', 'decoding' => 'async']); ?>
                            </a>
                        <?php endif; ?>
                        <h2 class="card-title"><a href="<?php the_permalink(); ?>"><?php the_title(); ?></a></h2>
                        <p class="card-meta">
                            <time datetime="<?php echo esc_attr((string) get_the_date('c')); ?>"><?php echo esc_html((string) get_the_date()); ?></time>
                        </p>
                        <p class="card-excerpt"><?php echo esc_html(wp_trim_words(get_the_excerpt(), 24)); ?></p>
                    </article>
                <?php endwhile; ?>
            </div>
            <?php the_posts_pagination(['mid_size' => 2, 'prev_text' => '←', 'next_text' => '→']); ?>
        <?php else : ?>
            <p class="empty"><?php esc_html_e('Nothing to show here yet.', 'wp-starter'); ?></p>
        <?php endif; ?>
    </div>
</main>

<?php get_footer();

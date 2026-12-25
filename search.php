<?php
/**
 * Search results template.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="search">
    <div class="container">
        <header class="archive-header">
            <h1>
                <?php
                printf(
                    /* translators: %s is the search query string */
                    esc_html__('Search results for: %s', 'wp-starter'),
                    '<em>' . esc_html(get_search_query()) . '</em>'
                );
                ?>
            </h1>
            <?php get_search_form(); ?>
        </header>

        <?php if (have_posts()) : ?>
            <div class="grid-auto">
                <?php while (have_posts()) : the_post();
                    get_template_part('tpl-parts/card', 'search');
                endwhile; ?>
            </div>
            <?php the_posts_pagination(['mid_size' => 2, 'prev_text' => '←', 'next_text' => '→']); ?>
        <?php else : ?>
            <p class="empty"><?php esc_html_e('No results. Try a different query.', 'wp-starter'); ?></p>
        <?php endif; ?>
    </div>
</main>

<?php get_footer();

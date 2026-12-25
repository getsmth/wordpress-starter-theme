<?php
/**
 * Single post template.
 */
defined('ABSPATH') || exit;

get_header(); ?>

<main id="main" class="single">
    <?php while (have_posts()) : the_post(); ?>
        <article <?php post_class('single-article'); ?>>
            <header class="single-header">
                <div class="container container-narrow">
                    <p class="single-meta">
                        <time datetime="<?php echo esc_attr((string) get_the_date('c')); ?>"><?php echo esc_html((string) get_the_date()); ?></time>
                    </p>
                    <h1><?php the_title(); ?></h1>
                </div>
            </header>

            <?php if (has_post_thumbnail()) : ?>
                <figure class="single-cover">
                    <?php the_post_thumbnail('hero', ['loading' => 'eager', 'fetchpriority' => 'high']); ?>
                </figure>
            <?php endif; ?>

            <div class="single-content container container-narrow">
                <?php the_content(); ?>
            </div>

            <footer class="single-footer container container-narrow">
                <?php
                $next_post = get_adjacent_post(false, '', false);
                $prev_post = get_adjacent_post(false, '', true);
                $next = $next_post instanceof WP_Post ? $next_post->ID : 0;
                $prev = $prev_post instanceof WP_Post ? $prev_post->ID : 0;
                if ($prev || $next) : ?>
                    <nav class="post-nav" aria-label="<?php esc_attr_e('Post navigation', 'wp-starter'); ?>">
                        <?php if ($prev) : ?>
                            <a class="prev" href="<?php echo esc_url((string) get_permalink($prev)); ?>">← <?php echo esc_html(get_the_title($prev)); ?></a>
                        <?php endif; ?>
                        <?php if ($next) : ?>
                            <a class="next" href="<?php echo esc_url((string) get_permalink($next)); ?>"><?php echo esc_html(get_the_title($next)); ?> →</a>
                        <?php endif; ?>
                    </nav>
                <?php endif; ?>
            </footer>
        </article>
    <?php endwhile; ?>
</main>

<?php get_footer();

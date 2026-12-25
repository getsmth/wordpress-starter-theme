<?php
/**
 * Front page.
 *
 * front-page.php wins the template hierarchy for the static front page — above
 * any page template the page itself has assigned. So first defer to a custom
 * template if one is set (e.g. a homepage built on the "Media" or "Style Guide"
 * template, or a project's own page-home.php). Otherwise render whatever blocks
 * the user placed on the homepage (the default hero-driven pattern).
 */
defined('ABSPATH') || exit;

$wps_front_id  = (int) get_option('page_on_front');
$wps_front_tpl = $wps_front_id ? (string) get_page_template_slug($wps_front_id) : '';
if ($wps_front_tpl && $wps_front_tpl !== 'default') {
    $wps_front_path = locate_template($wps_front_tpl);
    if ($wps_front_path) {
        include $wps_front_path;
        return;
    }
}

get_header(); ?>

<main id="main" class="front-page">
    <?php if (have_posts()) : while (have_posts()) : the_post(); ?>
        <?php the_content(); ?>
    <?php endwhile; endif; ?>
</main>

<?php get_footer();

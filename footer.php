<footer class="footer">
    <div class="container footer-inner">
        <div class="footer-brand">
            <a href="<?php echo esc_url(home_url('/')); ?>"><?php bloginfo('name'); ?></a>
            <p><?php bloginfo('description'); ?></p>
        </div>
        <nav class="footer-nav" aria-label="<?php esc_attr_e('Footer', 'wp-starter'); ?>">
            <?php
            $links = function_exists('get_field') ? get_field('footer_links', 'option') : null;
            if ($links) {
                foreach ($links as $link) {
                    printf(
                        '<a href="%s">%s</a>',
                        esc_url($link['url'] ?? '#'),
                        esc_html($link['label'] ?? '')
                    );
                }
            } elseif (has_nav_menu('footer')) {
                wp_nav_menu([
                    'theme_location' => 'footer',
                    'container'      => '',
                    'items_wrap'     => '%3$s',
                    'depth'          => 1,
                ]);
            }
            ?>
        </nav>
    </div>
    <div class="footer-bottom">
        <div class="container">
            <span>&copy; <?php echo esc_html(gmdate('Y')); ?> <?php bloginfo('name'); ?></span>
        </div>
    </div>
</footer>

<?php wp_footer(); ?>
</body>
</html>

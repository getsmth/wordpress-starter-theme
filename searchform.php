<?php
/**
 * Custom search form. Override at theme level by editing this file.
 */
defined('ABSPATH') || exit;
?>
<form role="search" method="get" class="search-form" action="<?php echo esc_url(home_url('/')); ?>">
    <label class="visually-hidden" for="s"><?php esc_html_e('Search', 'wp-starter'); ?></label>
    <input type="search" id="s" name="s" placeholder="<?php esc_attr_e('Search…', 'wp-starter'); ?>" value="<?php echo esc_attr(get_search_query()); ?>" autocomplete="off">
    <button type="submit" class="btn btn-primary"><?php esc_html_e('Search', 'wp-starter'); ?></button>
</form>

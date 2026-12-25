<?php
/**
 * Block: {{TITLE}}
 * Variables: $block, $is_preview{{INNER_VAR}} (provided by ACF)
 */
defined('ABSPATH') || exit;

{{FIELD_VARS}}

$anchor = !empty($block['anchor']) ? sanitize_html_class($block['anchor']) : '';
$class  = 'block-{{SLUG}} wps-{{SLUG}}';
if (!empty($block['className'])) {
    $class .= ' ' . (string) $block['className'];
}
?>
<{{TAG}}
    <?php if ($anchor) : ?>id="<?php echo esc_attr($anchor); ?>"<?php endif; ?>
    class="<?php echo esc_attr($class); ?>"
>
{{BODY}}
</{{TAG}}>

<?php
/**
 * scaffold-block.php — generate a new ACF block in blocks/<slug>/.
 *
 * Usage:
 *   php bin/scaffold-block.php <slug> [--type=section|primitive] [--fields=image,heading,body,cta] [--title="Display title"]
 *
 *   --type=section    Top-level block (no parent restriction, anchorable, alignable). Default.
 *   --type=primitive  Leaf block, parent: ['acf/section'], used inside a section's InnerBlocks slot.
 *   --fields          Comma-separated field shortcodes from this menu:
 *                       image | heading | body | cta | eyebrow | video | icon
 *                     Shortcuts ship with sensible ACF defaults. Refine the generated
 *                     field group in inc/acf-json/group_block_<slug>.json — or in
 *                     ACF → Field Groups, which re-syncs to that file on save.
 *   --title           Human-readable title. Defaults to ucfirst(slug).
 *
 * The block registers itself — inc/blocks.php auto-discovers any blocks/<slug>/
 * that contains a block.json (no array to edit). Its field group is ACF Local
 * JSON in inc/acf-json/ (the source of truth), loaded via acf/settings/load_json.
 * To EXCLUDE a block without deleting the folder, filter its slug out of
 * wps_registered_blocks (the filter excludes; it can no longer add):
 *   add_filter('wps_registered_blocks', fn($slugs) => array_diff($slugs, ['<slug>']));
 */

if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "scaffold-block.php must run from CLI\n");
    exit(1);
}

$args = $argv;
array_shift($args); // script name
$slug = '';
$opts = ['type' => 'section', 'fields' => '', 'title' => ''];
foreach ($args as $arg) {
    if (str_starts_with($arg, '--')) {
        [$k, $v] = array_pad(explode('=', substr($arg, 2), 2), 2, '');
        if (array_key_exists($k, $opts)) {
            $opts[$k] = trim($v, '"\'');
        }
    } elseif ($slug === '') {
        $slug = $arg;
    }
}

if ($slug === '') {
    fwrite(STDERR, "Missing <slug>. Usage: php bin/scaffold-block.php <slug> [--type=section|primitive] [--fields=...] [--title=...]\n");
    exit(1);
}

$slug = strtolower(preg_replace('/[^a-z0-9-]/i', '-', $slug));
if (!preg_match('/^[a-z][a-z0-9-]*$/', $slug)) {
    fwrite(STDERR, "Slug must be kebab-case starting with a letter, got: {$slug}\n");
    exit(1);
}

$type     = in_array($opts['type'], ['section', 'primitive'], true) ? $opts['type'] : 'section';
$title    = $opts['title'] !== '' ? $opts['title'] : ucwords(str_replace('-', ' ', $slug));
$root     = dirname(__DIR__);
$dest     = $root . '/blocks/' . $slug;
$tpl_dir  = __DIR__ . '/templates';
$php_slug = str_replace('-', '_', $slug);

$group_key = "group_block_{$php_slug}";
$json_path = $root . '/inc/acf-json/' . $group_key . '.json';

if (is_dir($dest)) {
    fwrite(STDERR, "Block dir already exists: {$dest}\n");
    exit(1);
}
if (file_exists($json_path)) {
    fwrite(STDERR, "Field group JSON already exists: {$json_path}\n");
    exit(1);
}
mkdir($dest, 0755, true);

$field_codes = array_filter(array_map('trim', explode(',', $opts['fields'])));
[$field_defs, $field_vars, $body_html, $tag] = render_block_body($field_codes, $slug, $type);

$replacements = [
    '{{SLUG}}'        => $slug,
    '{{PHP_SLUG}}'    => $php_slug,
    '{{TITLE}}'       => $title,
    '{{DESCRIPTION}}' => $type === 'primitive'
        ? sprintf('%s primitive — designed to live inside an acf/section InnerBlocks slot.', $title)
        : sprintf('%s section.', $title),
    '{{ICON}}'        => $type === 'primitive' ? 'screenoptions' : 'align-wide',
    '{{PARENT}}'      => $type === 'primitive' ? '"parent": ["acf/section"],' : '',
    '{{KEYWORDS}}'    => '"' . $slug . '"',
    '{{ALIGN}}'       => $type === 'primitive' ? 'false' : '["wide", "full"]',
    '{{FIELD_VARS}}'  => $field_vars,
    '{{BODY}}'        => $body_html,
    '{{TAG}}'         => $tag,
    '{{INNER_VAR}}'   => $type === 'section' ? ', $content' : '',
];

stamp("$tpl_dir/block.json.tpl",    "$dest/block.json",    $replacements);
stamp("$tpl_dir/template.php.tpl",  "$dest/template.php",  $replacements);
write_field_group_json($json_path, $group_key, $title, $slug, $field_defs);

$count = count($field_defs);
fwrite(STDOUT, "✅ Created blocks/{$slug}/ (block.json, template.php)\n");
fwrite(STDOUT, "✅ Created inc/acf-json/{$group_key}.json ({$count} field" . ($count === 1 ? '' : 's') . ")\n");
fwrite(STDOUT, "It auto-registers via block.json discovery; fields load from JSON.\n");
fwrite(STDOUT, "In ACF → Field Groups it appears under \"Sync available\" — click Sync to edit it in the UI.\n");
exit(0);

// ────────────────────────────────────────────────────────────────────────────

function stamp(string $tpl, string $dest, array $replacements): void {
    $body = file_get_contents($tpl);
    $body = strtr($body, $replacements);
    file_put_contents($dest, $body);
}

/**
 * Writes a canonical ACF Local JSON field group bound to this block. ACF fills
 * the remaining field defaults on load and rewrites this file in full form on
 * the first edit in ACF → Field Groups.
 */
function write_field_group_json(string $path, string $key, string $title, string $slug, array $fields): void {
    $group = [
        'key'                   => $key,
        'title'                 => $title,
        'fields'                => $fields,
        'location'              => [[['param' => 'block', 'operator' => '==', 'value' => "acf/{$slug}"]]],
        'menu_order'            => 0,
        'position'              => 'normal',
        'style'                 => 'default',
        'label_placement'       => 'top',
        'instruction_placement' => 'label',
        'hide_on_screen'        => '',
        'active'                => true,
        'description'           => '',
        'show_in_rest'          => 0,
        'modified'              => time(),
    ];
    $json = json_encode($group, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    file_put_contents($path, $json . "\n");
}

/**
 * Builds the ACF field definitions, PHP variable extraction, and HTML body
 * from a list of field shortcodes. Returns [field_defs, field_vars, body_html, tag].
 */
function render_block_body(array $codes, string $slug, string $type): array {
    $php_slug = str_replace('-', '_', $slug);
    $fields = [];
    $vars   = [];
    $body   = [];

    $known = [
        'eyebrow' => ['key' => 'eyebrow', 'type' => 'text',     'label' => 'Eyebrow'],
        'heading' => ['key' => 'title',   'type' => 'text',     'label' => 'Title', 'required' => 1],
        'body'    => ['key' => 'body',    'type' => 'textarea', 'label' => 'Body',  'rows' => 3],
        'image'   => ['key' => 'image',   'type' => 'image',    'label' => 'Image', 'return_format' => 'array', 'preview_size' => 'medium'],
        'video'   => ['key' => 'video',   'type' => 'url',      'label' => 'Video URL'],
        'icon'    => ['key' => 'icon',    'type' => 'text',     'label' => 'Icon class'],
        'cta'     => null, // expands to two fields below
    ];

    foreach ($codes as $code) {
        if (!array_key_exists($code, $known)) continue;
        if ($code === 'cta') {
            $fields[] = field_def("field_{$php_slug}_cta_label", 'cta_label', 'text', 'CTA label');
            $fields[] = field_def("field_{$php_slug}_cta_url",   'cta_url',   'url',  'CTA URL');
            $vars[] = '$cta_label = wps_field(\'cta_label\');';
            $vars[] = '$cta_url   = wps_field(\'cta_url\');';
            $body[] = "    <?php if (\$cta_label && \$cta_url) : ?>\n        <a class=\"btn btn-primary wps-{$slug}__cta\" href=\"<?php echo esc_url(\$cta_url); ?>\"><?php echo esc_html(\$cta_label); ?></a>\n    <?php endif; ?>";
            continue;
        }
        $spec = $known[$code];
        $key  = "field_{$php_slug}_{$spec['key']}";
        $fields[] = field_def($key, $spec['key'], $spec['type'], $spec['label'], $spec);
        $var_name = '$' . $spec['key'];
        $vars[] = "{$var_name} = wps_field('{$spec['key']}');";
        $body[] = body_html_for($code, $spec['key'], $slug);
    }

    if ($type === 'section') {
        $body[] = "    <div class=\"wps-{$slug}__content\">";
        $body[] = "        <InnerBlocks />";
        $body[] = "    </div>";
        $tag = 'section';
    } else {
        $tag = 'article';
    }

    return [
        $fields,
        implode("\n", $vars),
        implode("\n", $body),
        $tag,
    ];
}

/**
 * One ACF field definition (associative array, ready for JSON). ACF applies the
 * rest of its per-type defaults on load.
 */
function field_def(string $key, string $name, string $type, string $label, array $spec = []): array {
    $field = ['key' => $key, 'label' => $label, 'name' => $name, 'type' => $type];
    foreach (['required', 'rows', 'return_format', 'preview_size'] as $k) {
        if (isset($spec[$k])) {
            $field[$k] = $spec[$k];
        }
    }
    return $field;
}

function body_html_for(string $code, string $name, string $slug): string {
    switch ($code) {
        case 'eyebrow':
        case 'heading':
            $tag = $code === 'heading' ? 'h2' : 'p';
            return "    <?php if (\${$name}) : ?><{$tag} class=\"wps-{$slug}__{$name}\"><?php echo esc_html(\${$name}); ?></{$tag}><?php endif; ?>";
        case 'body':
            return "    <?php if (\${$name}) : ?><p class=\"wps-{$slug}__body\"><?php echo esc_html(\${$name}); ?></p><?php endif; ?>";
        case 'image':
            return "    <?php if (\${$name}) : ?><div class=\"wps-{$slug}__image\"><?php echo function_exists('wps_acf_image') ? wps_acf_image(\${$name}, 'medium', ['class' => 'wps-{$slug}__img', 'loading' => 'lazy']) : ''; ?></div><?php endif; ?>";
        case 'video':
            return "    <?php if (\${$name}) : ?><video class=\"wps-{$slug}__video\" autoplay muted loop playsinline preload=\"metadata\"><source src=\"<?php echo esc_url(\${$name}); ?>\" type=\"video/mp4\"></video><?php endif; ?>";
        case 'icon':
            return "    <?php if (\${$name}) : ?><span class=\"wps-{$slug}__icon\" aria-hidden=\"true\"><i class=\"<?php echo esc_attr(\${$name}); ?>\"></i></span><?php endif; ?>";
        default:
            return '';
    }
}

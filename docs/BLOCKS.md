# Building blocks — Container + Primitives pattern

`wp-starter` ships an ACF block library designed around a **container +
primitives** pattern. One generic `acf/section` wraps any combination of
small purpose-built primitives via InnerBlocks. This makes the
HTML-prototype → ACF-block port fast and reusable across projects.

## The pattern at a glance

```
acf/section [bg=hero.webp overlay=medium layout=grid-3 padding=loose]
  ├── acf/feature-card  (icon + heading + body + CTA)  ×3
  ├── acf/stat-tile     (number + label)                ×3
  ├── acf/logo-tile     (image + link)                  ×n
  └── acf/cta-band      (heading + body + buttons)      ×1
```

Mix primitives with core blocks too — `core/heading`, `core/paragraph`,
`core/columns`, `core/image`. Restrict the slot per-section with the
`wps_section_allowed_blocks` filter.

## Why container + primitives (and not per-section monoliths)

| Question                                       | Container + Primitives                                     | Monolith per section                                |
|------------------------------------------------|-------------------------------------------------------------|-----------------------------------------------------|
| Hero on Project A vs B — different field set?  | One container; swap inner primitives                        | Two near-identical blocks to maintain               |
| "Add a 4th card to services"                   | Drop one more `feature-card`                                | Add a new repeater row in fixed ACF group           |
| Designer reshuffles layout                     | Change `layout=grid-3` → `grid-4` in the editor             | Re-code block template + push                       |
| Cross-project reuse                            | Primitives are stable; container is a thin wrapper          | Each block ships its own visuals; reuse means rename|
| Cost                                           | 1 mental model, 4 primitives                                | N blocks per project, grows linearly                |

The self-contained blocks (`hero`, `services`, `stats`, etc.) are
**available too** for projects that prefer them. This pattern doesn't
replace them; it's the recommended path for anything new.

## Container — `acf/section`

Fields surfaced in the editor sidebar:

- **Header**: eyebrow, title, intro (rendered above InnerBlocks; all optional)
- **Layout**: `stack | grid-2 | grid-3 | grid-4 | auto-fit` — wraps InnerBlocks
- **Max width**: `narrow (760) | default (1200) | wide (1440) | full`
- **Padding**: `none | tight | normal | loose` — vertical only
- **Background**: `none | color | image | video`
  - Color = "use a `className` and style it in `src/scss/main.scss`"
  - Image and video reuse `wps_section_bg()` (CLS-safe, srcset-aware, overlay-tiered)
  - Overlay: `none | subtle | medium | strong`
- **Anchor + alignment**: native WP supports (wide / full bleed)

CSS classes generated:

```
.wps-section
.wps-section--layout-grid-3
.wps-section--max-default
.wps-section--pad-normal
.wps-section--bg-image  .has-wps-section-bg
```

## Primitives

| Slug              | Purpose                                | Fields                                                          |
|-------------------|----------------------------------------|-----------------------------------------------------------------|
| `feature-card`    | Service / feature / capability tile    | visual_type (none/icon/image), icon, image, eyebrow, title, body, cta_label, cta_url |
| `stat-tile`       | Big number for stats grids             | prefix, number (str), suffix, label, sublabel                   |
| `logo-tile`       | Partner / client logo                  | image, name, url, style (natural / mono / mono-dark)             |
| `cta-band`        | Closing call-to-action                 | eyebrow, title, body, primary_label, primary_url, primary_modal, secondary_label, secondary_url, align |

Each ships with `block.json`, `template.php` and `style.scss`; its ACF field
group lives as Local JSON in `inc/acf-json/group_block_<slug>.json`. Shared
tokens are in `src/scss/blocks.scss`.

## The HTML → ACF block port workflow

Given a static HTML section, for example a "Services" grid (3×2 cards):

```html
<section id="services" class="services">
  <h2>Services</h2>
  <div class="services-grid">
    <article class="service">
      <i class="dashicons-hammer"></i>
      <h3>Repairs</h3>
      <p>Short description of the service.</p>
      <a href="/services/repairs">Learn more →</a>
    </article>
    <!-- ×5 more -->
  </div>
</section>
```

1. **Identify the outer container** → `acf/section` with `layout=grid-3`,
   `max_width=default`, `padding=normal`, anchor `services`, title
   "Services", no background.
2. **Identify the repeating inner chunks** → each card maps to
   `acf/feature-card` with `visual_type=icon`. Put six of them in the
   InnerBlocks slot.
3. **Author the content** in the editor: title, body and icon class per card.
4. **Style overrides** (optional): add a class such as `services-grid` to the
   section if the project needs its own spacing.

## Restricting the slot per section

By default a section accepts any block. Lock down the slot for a specific
section via the filter:

```php
add_filter('wps_section_allowed_blocks', function ($allowed, $block) {
    // Lock the "Stats" section to stat-tiles only
    if (($block['anchor'] ?? '') === 'stats') {
        return ['acf/stat-tile'];
    }
    return $allowed;
}, 10, 2);
```

Pre-seed an InnerBlocks template:

```php
add_filter('wps_section_inner_template', function ($template, $block) {
    if (($block['anchor'] ?? '') === 'partners') {
        return array_fill(0, 6, ['acf/logo-tile', []]);
    }
    return $template;
}, 10, 2);
```

## Scaffold a new block

```bash
php bin/scaffold-block.php services-with-tabs --type=section --fields=eyebrow,heading,body
php bin/scaffold-block.php team-card           --type=primitive --fields=image,heading,body,cta
```

`--type=section` makes the new block top-level and alignable.
`--type=primitive` sets `parent: ["acf/section"]` so it can only sit
inside a section. `--fields` picks from `eyebrow | heading | body |
image | video | icon | cta`. Refine the generated
`inc/acf-json/group_block_<slug>.json` afterwards — or in ACF → Field Groups —
to add features the generator doesn't expose (repeaters, conditional logic,
groups).

The block registers itself — `inc/blocks.php` auto-discovers any
`blocks/<slug>/` that contains a `block.json`; its field group loads as Local
JSON from `inc/acf-json/`. There is no registry to edit. To *exclude* a block without deleting it,
filter its slug out of `wps_registered_blocks`.

## Auto-discovery, render helpers & the inserter

- **Blocks auto-register.** `inc/blocks.php` scans `blocks/*/block.json` —
  drop a folder and it's live; its field group loads as Local JSON from
  `inc/acf-json/`. The `wps_registered_blocks` filter *excludes* slugs; it no
  longer lists them.
- **Render helpers** keep each `template.php` short:
  `wps_block_attrs($block, 'hero', wps_scheme_classes())` builds the
  ` id="…" class="…"` wrapper from the block's anchor/className/align;
  `wps_field` / `wps_sub` read ACF safely; `wps_icon` inlines a `wp_kses`-
  sanitized SVG.
- **Inserter.** Off by default — every block is available. Opt in to lock
  editors to a curated core set + the theme's `acf/*` blocks (administrators
  always keep the full inserter) with
  `add_filter('wps_restrict_inserter', '__return_true')`.

## When to reach for a monolith instead

The self-contained blocks make sense when:

- The section has a hard structural contract (e.g. a marquee with a
  precise repeater of partner logos that animates).
- A repeater is genuinely the right ACF shape (one ACF group, one
  editor row, fixed schema).
- The section is so project-specific that abstracting it costs more
  than it saves.

Otherwise: reach for the section + primitives pattern.

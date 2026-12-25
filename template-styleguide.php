<?php
/**
 * Template Name: Style Guide
 * Template Post Type: page
 *
 * A single-page demo of the theme's design system — typography, colour tokens,
 * buttons, forms, rich-text (prose), and components. Static showcase: nothing
 * here is editor-driven, so it mirrors the real CSS in src/scss/main.scss.
 *
 * Use it: create a Page, assign "Style Guide" under Page Attributes → Template
 * (or let the demo auto-provisioner create /style-guide — see
 * inc/theme-setup.php and the wps_demo_pages filter). Layout/chrome styles: src/scss/styleguide.scss.
 */
defined('ABSPATH') || exit;

/** Colour tokens to render as swatches: [CSS var, label, hex-for-copy]. */
$wps_sg_palette = [
    'Brand' => [
        ['--color-brand', 'Brand', '#1E3A8A'],
        ['--color-brand-dark', 'Brand dark', '#162d6e'],
        ['--color-accent', 'Accent', '#5fa8ff'],
    ],
    'Greyscale' => [
        ['--g900', 'g900', '#111827'],
        ['--g850', 'g850', '#161E2E'],
        ['--g800', 'g800', '#1F2937'],
        ['--g700', 'g700', '#374151'],
        ['--g500', 'g500', '#6B7280'],
        ['--g400', 'g400', '#9CA3AF'],
        ['--g200', 'g200', '#E5E7EB'],
        ['--g100', 'g100', '#F1F5F9'],
        ['--g050', 'g050', '#F8FAFC'],
        ['--white', 'white', '#FFFFFF'],
    ],
];

/** Type scale to render: [tag, label, sample]. */
$wps_sg_type = [
    ['h1', 'Heading 1 · clamp(2rem, 5vw, 3.5rem)'],
    ['h2', 'Heading 2 · clamp(1.6rem, 3.5vw, 2.5rem)'],
    ['h3', 'Heading 3 · clamp(1.1rem, 2vw, 1.5rem)'],
    ['h4', 'Heading 4'],
    ['h5', 'Heading 5'],
    ['h6', 'Heading 6'],
];

get_header(); ?>

<main id="main" class="wps-styleguide">
    <header class="sg-hero">
        <div class="container container-narrow">
            <span class="eyebrow"><?php echo esc_html(wp_get_theme()->get('Name')); ?> · v<?php echo esc_html(wp_get_theme()->get('Version')); ?></span>
            <h1><?php echo esc_html(get_the_title()) ?: 'Style Guide'; ?></h1>
            <p class="sg-lead">Typography, colour tokens, buttons, forms and components — a living reference for the theme's design system. Swap the <code>:root</code> tokens in <code>src/scss/main.scss</code> and this page reflects them.</p>
            <nav class="sg-toc" aria-label="Style guide sections">
                <a href="#colors">Colours</a>
                <a href="#typography">Typography</a>
                <a href="#prose">Prose</a>
                <a href="#buttons">Buttons</a>
                <a href="#forms">Forms</a>
                <a href="#components">Components</a>
            </nav>
        </div>
    </header>

    <div class="container">

        <!-- ===== Colours ===== -->
        <section id="colors" class="sg-section">
            <h2 class="sg-section__title">Colours</h2>
            <?php foreach ($wps_sg_palette as $group => $swatches) : ?>
                <h3 class="sg-section__sub"><?php echo esc_html($group); ?></h3>
                <ul class="sg-swatches">
                    <?php foreach ($swatches as [$var, $label, $hex]) : ?>
                        <li class="sg-swatch">
                            <span class="sg-swatch__chip" style="background: var(<?php echo esc_attr($var); ?>);"></span>
                            <span class="sg-swatch__name"><?php echo esc_html($label); ?></span>
                            <code class="sg-swatch__var"><?php echo esc_html($var); ?></code>
                            <code class="sg-swatch__hex"><?php echo esc_html($hex); ?></code>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endforeach; ?>
        </section>

        <!-- ===== Typography ===== -->
        <section id="typography" class="sg-section">
            <h2 class="sg-section__title">Typography</h2>
            <p class="sg-note">Headings: <code>var(--font-heading)</code> — Montserrat. Body: <code>var(--font-body)</code> — Inter. Both self-hosted (see <code>inc/fonts.php</code>).</p>

            <?php foreach ($wps_sg_type as [$tag, $label]) : ?>
                <div class="sg-type-row">
                    <span class="sg-type-row__label"><?php echo esc_html($label); ?></span>
                    <<?php echo esc_html($tag); ?> class="sg-type-row__sample">The quick brown fox</<?php echo esc_html($tag); ?>>
                </div>
            <?php endforeach; ?>

            <div class="sg-type-row">
                <span class="sg-type-row__label">.eyebrow</span>
                <span class="eyebrow">Section eyebrow</span>
            </div>
            <div class="sg-type-row">
                <span class="sg-type-row__label">Body / paragraph</span>
                <p class="sg-type-row__sample">The quick brown fox jumps over the lazy dog. Body copy uses Inter at 16px / 1.6 line-height with a comfortable measure for reading. <a href="#">This is an inline link</a> inside a paragraph.</p>
            </div>
            <div class="sg-type-row">
                <span class="sg-type-row__label">Lead</span>
                <p class="sg-lead sg-type-row__sample">A lead paragraph introduces a section at a slightly larger size and muted tone.</p>
            </div>
            <div class="sg-type-row">
                <span class="sg-type-row__label">Small / muted</span>
                <p class="sg-type-row__sample"><small>Small print and secondary metadata sit at 13–14px in a muted grey.</small></p>
            </div>
        </section>

        <!-- ===== Prose / rich text ===== -->
        <section id="prose" class="sg-section">
            <h2 class="sg-section__title">Prose &amp; rich text</h2>
            <p class="sg-note">How editor content (the WYSIWYG / classic paragraph) renders — lists, quotes, code, tables, rules.</p>

            <div class="sg-prose">
                <h3>A third-level heading in prose</h3>
                <p>Paragraph text with <strong>bold</strong>, <em>italic</em>, <a href="#">a link</a>, and <code>inline code</code>. The measure stays readable and spacing between blocks is consistent.</p>

                <h4>Unordered list</h4>
                <ul>
                    <li>First item in an unordered list</li>
                    <li>Second item, with a longer line that wraps onto the next line to show leading
                        <ul>
                            <li>A nested item</li>
                            <li>Another nested item</li>
                        </ul>
                    </li>
                    <li>Third item</li>
                </ul>

                <h4>Ordered list</h4>
                <ol>
                    <li>Discover the requirements</li>
                    <li>Design the system</li>
                    <li>Build &amp; verify</li>
                </ol>

                <blockquote>
                    <p>“Design is not just what it looks like and feels like. Design is how it works.”</p>
                    <cite>— A pull-quote with attribution</cite>
                </blockquote>

                <h4>Table</h4>
                <table>
                    <thead>
                        <tr><th>Token</th><th>Value</th><th>Use</th></tr>
                    </thead>
                    <tbody>
                        <tr><td><code>--container</code></td><td>1200px</td><td>Max content width</td></tr>
                        <tr><td><code>--radius</code></td><td>12px</td><td>Card / media corners</td></tr>
                        <tr><td><code>--gap</code></td><td>24px</td><td>Grid gutters</td></tr>
                    </tbody>
                </table>

                <h4>Code block</h4>
                <pre><code>function wps_field( $name, $default = '' ) {
    $value = get_field( $name );
    return $value !== null ? $value : $default;
}</code></pre>

                <hr>
                <p>A horizontal rule separates passages of content above and below.</p>
            </div>
        </section>

        <!-- ===== Buttons ===== -->
        <section id="buttons" class="sg-section">
            <h2 class="sg-section__title">Buttons</h2>
            <p class="sg-note">Classes: <code>.btn</code> + <code>.btn-primary</code> / <code>.btn-ghost</code>.</p>
            <div class="sg-row">
                <a href="#" class="btn btn-primary">Primary action</a>
                <a href="#" class="btn btn-ghost">Ghost / secondary</a>
                <button type="button" class="btn btn-primary">Button element</button>
                <a href="#" class="btn btn-ghost" aria-disabled="true" style="opacity:.5;pointer-events:none;">Disabled</a>
            </div>
            <div class="sg-row sg-row--dark">
                <a href="#" class="btn btn-primary">On dark</a>
                <a href="#" class="btn btn-ghost" style="color:#fff;border-color:rgba(255,255,255,.25);">Ghost on dark</a>
            </div>
        </section>

        <!-- ===== Forms ===== -->
        <section id="forms" class="sg-section">
            <h2 class="sg-section__title">Forms</h2>
            <p class="sg-note">Inputs inherit <code>.form-row</code> styling — focus uses the brand glow.</p>
            <form class="form-row sg-form" onsubmit="return false;">
                <label>Full name
                    <input type="text" placeholder="Jane Appleseed">
                </label>
                <label>Email
                    <input type="email" placeholder="jane@example.com">
                </label>
                <label>Subject
                    <select>
                        <option>General enquiry</option>
                        <option>Project brief</option>
                        <option>Support</option>
                    </select>
                </label>
                <label>Message
                    <textarea rows="4" placeholder="How can we help?"></textarea>
                </label>
                <fieldset class="sg-fieldset">
                    <legend>Preferences</legend>
                    <label class="sg-choice"><input type="checkbox" checked> Subscribe to updates</label>
                    <label class="sg-choice"><input type="radio" name="sg-contact" checked> Email me</label>
                    <label class="sg-choice"><input type="radio" name="sg-contact"> Call me</label>
                </fieldset>
                <div class="sg-row">
                    <button type="submit" class="btn btn-primary">Submit</button>
                    <button type="reset" class="btn btn-ghost">Reset</button>
                </div>
                <p class="form-message success">Looks good — this is a success message.</p>
                <p class="form-message error">Something went wrong — this is an error message.</p>
            </form>
        </section>

        <!-- ===== Components ===== -->
        <section id="components" class="sg-section">
            <h2 class="sg-section__title">Components</h2>
            <p class="sg-note">A few shared building blocks. Full ACF blocks live under <code>blocks/</code>.</p>
            <div class="grid-auto">
                <article class="card">
                    <div class="card-meta">Card · component</div>
                    <h3 class="card-title">Card title goes here</h3>
                    <p class="card-excerpt">Cards are used across archives and search. Hover to see the lift + brand border.</p>
                    <a href="#" class="btn btn-ghost">Read more</a>
                </article>
                <article class="card">
                    <span class="eyebrow">Eyebrow</span>
                    <h3 class="card-title">With an eyebrow label</h3>
                    <p class="card-excerpt">The eyebrow utility adds a small uppercased, brand-coloured kicker above a heading.</p>
                </article>
                <article class="card">
                    <h3 class="card-title">Tokens drive everything</h3>
                    <p class="card-excerpt">Radius, spacing, colour and motion all read from CSS custom properties — change once, applies everywhere.</p>
                </article>
            </div>
        </section>

    </div>
</main>

<?php get_footer();

#!/usr/bin/env bash
#
# WP Starter — ACF-first guardrail.
#
# Fails the build (exit 1) when a block/template hardcodes media or asset paths
# instead of going through the theme's helpers. Render output must stay
# content-driven: images come from ACF via the theme image helpers, theme SVGs
# via wps_icon(). This catches the common leaks:
#
#   1. <img …> with a literal file src=            (use wps_image())
#   2. background-image:url('…literal…')            (use wps_bg_image_style()/wps_section_bg())
#   3. the literal string  wp-content/              (a hardcoded path into the install)
#   4. wp_get_attachment_url(123) / _image(123)     (hardcoded attachment ID — drive from ACF)
#
# Scanned: every blocks/**/template.php plus the theme's top-level PHP templates.
#
# Escape hatch: append the marker  // acf-first-ignore  on the offending line to
# suppress it — for the rare legitimate case.
#
# Wire it in:  package.json  "lint:acf-first": "bash bin/check-acf-first.sh"

set -euo pipefail

# Helper names quoted in failure messages. Retune here if a project renames them.
HELPERS='wps_image() / wps_bg_image_style() / wps_section_bg() / wps_icon()'

# Resolve the theme root from this script's location, so it runs from anywhere.
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
ROOT="$(cd "${SCRIPT_DIR}/.." && pwd)"
cd "${ROOT}"

IGNORE_MARKER='acf-first-ignore'
fail=0

# Collect files to scan: all block templates + top-level theme templates.
files=()
while IFS= read -r f; do
  files+=("$f")
done < <(find blocks -type f -name 'template.php' 2>/dev/null | sort)

for tpl in front-page.php index.php header.php footer.php page.php single.php archive.php search.php 404.php; do
  [[ -f "$tpl" ]] && files+=("$tpl")
done

if [[ ${#files[@]} -eq 0 ]]; then
  echo "check-acf-first: no block/templates found — nothing to scan."
  exit 0
fi

# report <file> <line-no> <line-text> <reason>
report() {
  local file="$1" lineno="$2" line="$3" reason="$4"
  if printf '%s' "$line" | grep -qF "$IGNORE_MARKER"; then
    return 0
  fi
  printf '%s:%s: %s\n' "$file" "$lineno" "$reason" >&2
  printf '    %s\n' "$(printf '%s' "$line" | sed 's/^[[:space:]]*//')" >&2
  fail=1
}

scan_pattern() {
  # scan_pattern <file> <grep-ERE> <reason>
  local file="$1" pattern="$2" reason="$3" lineno line
  while IFS= read -r match; do
    lineno="${match%%:*}"
    line="${match#*:}"
    report "$file" "$lineno" "$line" "$reason"
  done < <(grep -nEi "$pattern" "$file" 2>/dev/null || true)
}

for file in "${files[@]}"; do
  # 1) <img …> whose src points at a literal media file.
  scan_pattern "$file" '<img[^>]*[[:space:]]src[[:space:]]*=[[:space:]]*["'"'"'][^"'"'"'<]*\.(png|jpe?g|gif|svg|webp|avif)' \
    'hardcoded <img src> to a media file — use wps_image()'
  scan_pattern "$file" '<img[^>]*[[:space:]]src[[:space:]]*=[[:space:]]*["'"'"'](https?:)?/' \
    'hardcoded <img src> URL — use wps_image()'

  # 2) background-image:url( with a literal path (not a PHP-built value).
  scan_pattern "$file" 'background-image[[:space:]]*:[[:space:]]*url\([[:space:]]*["'"'"']?[^)<]*\.(png|jpe?g|gif|svg|webp|avif)' \
    'hardcoded background-image url() to a media file — use wps_bg_image_style()/wps_section_bg()'
  scan_pattern "$file" 'background-image[[:space:]]*:[[:space:]]*url\([[:space:]]*["'"'"']?(https?:)?/' \
    'hardcoded background-image url() path — use wps_bg_image_style()/wps_section_bg()'

  # 3) The literal "wp-content/" string — a hardcoded path into the install.
  scan_pattern "$file" 'wp-content/' \
    'literal "wp-content/" path in render output — load assets via helpers'

  # 4) Hardcoded attachment ID — content should come from ACF, not a baked-in ID.
  scan_pattern "$file" 'wp_get_attachment_(url|image|image_url|image_src)\([[:space:]]*[0-9]+' \
    'hardcoded attachment ID — drive media from ACF fields, not a literal ID'
done

if [[ "$fail" -ne 0 ]]; then
  echo "" >&2
  echo "check-acf-first: FAILED — render output must be ACF-driven." >&2
  echo "  Use ${HELPERS}," >&2
  echo "  or add  // ${IGNORE_MARKER}  on the line if it is intentional." >&2
  exit 1
fi

echo "check-acf-first: OK — no hardcoded media or asset paths found."
exit 0

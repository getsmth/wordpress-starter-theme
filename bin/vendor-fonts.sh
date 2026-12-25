#!/usr/bin/env bash
#
# Vendor the theme's font families as self-hosted *latin* variable woff2 into
# assets/fonts/, so inc/fonts.php flips off the Google Fonts CDN onto the local
# preload + @font-face path (privacy / GDPR + no render-blocking third-party req).
#
# Pulls the current woff2 straight from Google's css2 endpoint (so it tracks
# Google's latest version hashes — no file URLs are hard-coded). Latin subset
# only: a stray non-latin glyph falls back to the system font. To change the
# roster, edit CSS_URL + TARGETS below AND mirror inc/fonts.php::wps_local_fonts().
#
#   npm run fonts
#
set -euo pipefail

# ── Config (keep in sync with inc/fonts.php::wps_local_fonts) ─────────────────
CSS_URL='https://fonts.googleapis.com/css2?family=Inter:wght@400..700&family=Montserrat:wght@500..700&display=swap'
# (family, font-style) -> output filename.
TARGETS='[
  {"family":"Inter","style":"normal","file":"inter-variable.woff2"},
  {"family":"Montserrat","style":"normal","file":"montserrat-variable.woff2"}
]'
# ──────────────────────────────────────────────────────────────────────────────

DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="$DIR/assets/fonts"
UA="Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0.0.0 Safari/537.36"

mkdir -p "$OUT"

echo "→ fetching css2 (UA = modern Chrome, so Google serves variable woff2)…"
CSS="$(curl -fsSL --max-time 30 -A "$UA" "$CSS_URL")"

# For every "/* <subset> */ @font-face { … }" pair keep the LATIN block per
# (family, style), then resolve each target to its woff2 URL.
echo "$CSS" | node -e '
  const css = require("fs").readFileSync(0, "utf8");
  const targets = JSON.parse(process.argv[1]);
  const re = /\/\*\s*([\w-]+)\s*\*\/\s*@font-face\s*\{([^}]*)\}/g;
  const found = {};
  let m;
  while ((m = re.exec(css))) {
    if (m[1] !== "latin") continue;
    const body = m[2];
    const fam = (body.match(/font-family:\s*'\''([^'\'']+)'\''/) || [])[1];
    const style = (body.match(/font-style:\s*(\w+)/) || [])[1];
    const url = (body.match(/url\(([^)]+)\)/) || [])[1];
    if (fam && style && url) found[fam + "|" + style] = url;
  }
  for (const t of targets) {
    const url = found[t.family + "|" + t.style];
    if (!url) { console.error("MISSING latin face: " + t.family + " " + t.style); process.exit(1); }
    console.log(t.file + "\t" + url);
  }
' "$TARGETS" | while IFS=$'\t' read -r file url; do
  echo "→ $file"
  curl -fsSL --max-time 30 -A "$UA" "$url" -o "$OUT/$file"
  # Sanity: woff2 files start with the "wOF2" magic signature.
  if [ "$(head -c4 "$OUT/$file")" != "wOF2" ]; then
    echo "!! $file is not a valid woff2 (bad magic)" >&2
    exit 1
  fi
done

echo "✓ vendored $(ls -1 "$OUT"/*.woff2 2>/dev/null | wc -l | tr -d ' ') woff2 into assets/fonts/"
echo "  inc/fonts.php now serves them self-hosted (preload + @font-face)."

{
  "$schema": "https://schemas.wp.org/trunk/block.json",
  "apiVersion": 3,
  "name": "acf/{{SLUG}}",
  "title": "{{TITLE}}",
  "description": "{{DESCRIPTION}}",
  "category": "wp-starter",
  "icon": "{{ICON}}",
  {{PARENT}}
  "keywords": [{{KEYWORDS}}],
  "supports": { "anchor": true, "align": {{ALIGN}}, "html": false, "jsx": true },
  "acf": { "mode": "preview", "renderTemplate": "template.php" },
  "textdomain": "wp-starter"
}

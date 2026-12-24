# Lumos Exporter

A WordPress plugin, installed on a site that moves to Lumos, that lets the
Lumos site read it. Lumos then imports the content, Elementor layouts, media,
menus, approved comments, SEO fields and redirects (Lumos ADR 0004). The plugin only reads.

Made for WordPress 6.0 or later on PHP 7.4 or later, with or without
Elementor, Elementor Pro, Essential Addons, Yoast SEO, Rank Math,
Redirection, Polylang or WPML.

## Install and use

1. Zip the `lumos-exporter` folder and upload it in **Plugins → Add New →
   Upload Plugin**, then activate it.
2. In **Tools → Lumos export**, create a token. Copy it and the site address:
   the token is shown once and works for 24 hours.
3. In the Lumos admin, start an import with that address and token.
4. When the import is done, revoke the token, or delete the plugin, which
   removes everything it stored.

## What Lumos can read

Every route is a GET to `/?rest_route=/lumos-export/v1/<route>` (or
`/wp-json/lumos-export/v1/<route>`), with the token in an `X-Lumos-Token`
header. Without a valid token, the answer is 401. Lists come 50 items at a
time, in id order: `{"v": 1, "items": [...], "more": true}`, with `page`
counting from 1.

| Route | Answer |
|---|---|
| `manifest` | `site` (name, description, address, language, timezone, permalinks, front, icon, logo, theme, comments: open, registered), `versions` (exporter, wordpress, php, plugins), `kit` (the active Elementor kit's id), `counts` (entries per post type), `media` |
| `entries?type=` | id, type, status, slug, parent, order, title, excerpt, content, date, modified, author, address, image, comments (open or not), terms, template, language (code, translations), elementor (mode, version, data, settings, type, conditions, popup), seo, fields |
| `terms?taxonomy=` | id, name, slug, parent, description, language |
| `media` | id, address, file, type, width, height, alt, title, caption, date |
| `menus` | `locations` (location, name, menu) and `menus` (id, name, slug, items: id, parent, order, title, url, type, object, object_id, target, classes) |
| `comments` | id, post, parent (a comment id, or 0), author, url, date, content: approved comments only, never pingbacks, and never an email or address |
| `redirects` | source (redirection, rank-math, yoast), from, match, to, code |

Dates are in UTC, as `Y-m-d H:i:s`, or null for a draft that was never dated.
`entries` reads every status but trash, of every post type with an admin
screen, Elementor's templates (`elementor_library`) among them. Elementor data
comes as WordPress stores it, for Lumos to convert.

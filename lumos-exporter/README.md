# Lumos Exporter

A WordPress plugin, installed on a site that moves to Lumos, that lets the
Lumos site read it. Lumos then imports the content, Elementor layouts, media,
menus, approved comments, SEO fields, redirects, form submissions and users
(Lumos ADR 0004). The plugin only reads.

Made for WordPress 6.0 or later on PHP 7.4 or later, with or without
Elementor, Elementor Pro, Essential Addons, Yoast SEO, Rank Math,
Redirection, Polylang, WPML, ACF, Contact Form 7, Flamingo or WPForms.

## Install and use

1. Zip the `lumos-exporter` folder and upload it in **Plugins → Add New →
   Upload Plugin**, then activate it.
2. In **Tools → Lumos export**, create a token. Copy it and the site address:
   the token is shown once and works for the time chosen: 1, 7 or 30 days.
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
| `manifest` | `site` (name, description, address, language, timezone, permalinks, front, icon, logo, theme, comments: open, registered; formats: date, time, week_starts; per_page, indexed, sticky, css, registration: open, role), `versions` (exporter, wordpress, php, plugins), `kit` (the active Elementor kit's id), `counts` (entries per post type), `media`, `users` (a count), `types` and `taxonomies` (label, singular, public, hierarchical, base, archive or types, taxonomies or count), `languages` (plugin, default, list), `active` (file, name, version of each active plugin), `options` (theme_mods, theme: GeneratePress's `generate_settings` or Astra's `astra-settings` with the theme's defaults filled in, widgets: sidebars and settings, scripts: head, body, foot from Insert Headers and Footers, seo: Yoast's and Rank Math's site settings) |
| `entries?type=` | id, type, status, slug, parent, order, title, excerpt, content, date, modified, author, author_id, password (the entry's own, if it has one), format, address, image, comments (open or not), terms, template, language (code, translations), elementor (mode, version, data, settings, type, conditions, popup, shortcodes: what each Shortcode dynamic tag draws on the entry), seo, fields, meta (everything else stored on the entry) |
| `terms?taxonomy=` | id, name, slug, parent, description, language, link, meta, seo (Yoast's) |
| `media` | id, address, file, type, width, height, alt, title, caption, date, description, parent |
| `menus` | `locations` (location, name, menu) and `menus` (id, name, slug, items: id, parent, order, title, url, type, object, object_id, target, classes) |
| `comments` | id, post, parent (a comment id, or 0), author, user (a user id, or 0), url, date, content: approved comments only, never pingbacks, and never an email or address |
| `users` | id, login, email, name, first_name, last_name, nickname, description, locale, url, registered, roles, posts, avatar (a media id, or 0), password: the hash as WordPress keeps it, over HTTPS only, else null |
| `submissions` | Elementor Pro's form submissions: id, post, element, form, page, user, status, date, values; never the sender's IP address or browser |
| `redirects` | source (redirection, rank-math, yoast), from, match, to, code |

Dates are in UTC, as `Y-m-d H:i:s`, or null for a draft that was never dated.
`entries` reads every status but trash, of every post type with an admin
screen, Elementor's templates (`elementor_library`) among them, and ACF's
field groups and fields, Contact Form 7's and WPForms' forms and Flamingo's
messages, Polylang's string translations and WPCode's snippets. Settings keys that may hold a credential (passwords, secrets,
tokens, API keys, licences) are never sent. Elementor data
comes as WordPress stores it, for Lumos to convert.

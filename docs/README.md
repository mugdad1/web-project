# Code guides

Documentation for **this project's actual code**, layer by layer. Each guide
explains how the layer is built, the conventions to follow, and the mistakes to
avoid — not general language tutorials.

| Guide | Layer | Covers |
|---|---|---|
| [`html/html.md`](html/html.md) | HTML (M1) | Every page's structure, site flow, forms, navigation |
| [`css/css.md`](css/css.md) | CSS (M2) | Design tokens, both page shells, components, dark theme, responsive rules |
| [`js/js.md`](js/js.md) | JavaScript (M3) | `js/app.js`: helpers, features, `localStorage` keys, start-up order |
| [`php/php.md`](php/php.md) | PHP + database (M4) | Stack, request flow, auth, permissions, data model, email, admin, testing |

The Arabic HTML guide is in [`html/html-ar.md`](html/html-ar.md), with per-page
Arabic notes under [`html/pages/ar/`](html/pages/ar/).

## Where the code lives

| Path | What |
|---|---|
| repo root (`*.html`) | the static M1–M3 pages, kept for reference |
| `css/style.css`, `js/app.js` | the shared static stylesheet and script |
| `php/` | the final PHP + MariaDB application (was `m4/`) |
| `php/css/style.css`, `php/css/app.css` | the app's stylesheet (final green theme) |
| `php/schema.sql` | the database schema |
| `php/install.php` | creates tables, runs migrations, seeds the admin |

## Status

All milestones are complete (M1 HTML, M2 CSS, M3 JavaScript, M4 PHP + database).
Only final touches and end-to-end testing remain.

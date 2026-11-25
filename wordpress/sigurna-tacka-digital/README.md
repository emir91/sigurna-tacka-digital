# Sigurna tačka Digital — WordPress plugin

Embeds the existing Sigurna tačka Digital React application (this repository)
as a selectable WordPress Page template. Activation alone does **not** create,
publish, or modify any page — an administrator must create a Page and assign
the template before the app becomes visible.

React source stays in [`src/`](../../src) at the repository root; this folder
only contains the plugin's PHP integration and the production build output.

## 1. Build and package (run from the repository root)

```powershell
npm run build:wp        # builds the plugin bundle into wordpress/sigurna-tacka-digital/dist
npm run package:plugin  # runs lint + typecheck + build:wp, then creates release/sigurna-tacka-digital.zip
npm run test:modules    # frontend API and mapping checks using Node's test runner
```

`package:plugin` stops on the first failure (lint, typecheck, or build), and
validates that every asset referenced by the build manifest exists before
zipping. The resulting ZIP contains a single `sigurna-tacka-digital/` folder
at its root, ready for WordPress's plugin uploader.

With PHP installed, `php tests/modules-test.php` also runs focused module
validation and API contract checks using WordPress mocks, not a WordPress
installation.

These commands do not change the existing `npm run dev` or `npm run preview`
workflows, which keep using the default `vite.config.ts`.

### Local development

The standalone Vite page does not have WordPress runtime configuration. To
use the six local fixtures explicitly while developing, set
`VITE_USE_MOCK_DATA=true` before starting `npm run dev`. For example:

```powershell
$env:VITE_USE_MOCK_DATA = "true"
npm run dev
```

In macOS/Linux shells use `VITE_USE_MOCK_DATA=true npm run dev`. Unset the
variable to return to API mode. Fixtures are enabled only in Vite development
mode and are excluded from the plugin production build. Without WordPress
configuration or this explicit development option, the app shows an error
with a retry button; it never silently falls back to fixtures.

## 2. Install and activate

1. In the target WordPress admin, go to **Plugins → Add New Plugin → Upload
   Plugin**.
2. Upload `release/sigurna-tacka-digital.zip`.
3. Activate the plugin.

Activating the plugin registers the page template, module administration,
and API; it does not create or publish content on its own.

## 3. Create the app page

1. Create a new **Page** (not a Post).
2. Set the title to **"Sigurna tačka"**.
3. Set the page **slug/permalink** to `sigurna-tacka`.
4. Assign the template:
   - **Block themes** (e.g. Twenty Twenty-Five, and most themes bundled with
     WordPress Playground): in the Page sidebar's **Template** row, click the
     options button and choose **Change template**, then select
     **"Sigurna tačka Digital"** from the list.
   - **Classic themes**: in **Page Attributes → Template**, select
     **"Sigurna tačka Digital"** from the dropdown.
5. Publish the page.

The app then becomes available at `/sigurna-tacka/`, and its internal routes
remain exactly as built, since the app uses React Router's `HashRouter`
(no server-side rewrite rules or `.htaccess` changes are needed for these):

```
/sigurna-tacka/#/
/sigurna-tacka/#/moduli
/sigurna-tacka/#/moduli/licne-granice
/sigurna-tacka/#/podrska
```

If a different slug is used, substitute it above; the template and routing
behavior are unaffected by the slug itself.

## 4. Verify the page

- Load `/sigurna-tacka/` and confirm the app renders without the active
  theme's header, footer, title, or sidebar around it.
- Reload while on a hash route (e.g. `/sigurna-tacka/#/moduli`) and confirm
  the same page (and, once loaded, the same in-app route) comes back.
- Confirm other pages and wp-admin are unaffected: this plugin's script and
  styles are only enqueued on the page using the "Sigurna tačka Digital"
  template.

**Theme/plugin CSS conflicts must still be verified in the target WordPress
environment.** This plugin's styles are not scoped behind a strict reset, and
the active theme's global styles are not removed from the app page (the
standard `wp_head()`/`wp_footer()` hooks still run). A `sigurna-tacka-digital-app`
class is added to `<body>` on the app page only, so conflicting theme/plugin
CSS can be scoped against it if needed after reviewing the real site.

## 5. Testing in WordPress Playground

[WordPress Playground](https://playground.wordpress.net/) is useful for a
quick, disposable test of the built ZIP, including its default block theme
(e.g. Twenty Twenty-Five), without needing a real server:

1. Open `https://playground.wordpress.net/` and let it finish booting (it
   signs you in as `admin` automatically).
2. Go to **Plugins → Add New Plugin → Upload Plugin** and upload
   `release/sigurna-tacka-digital.zip`, then **Activate**.
3. Create the Page as in sections 3–4 above. On Playground's default block
   theme, use **Change template** in the Page sidebar's Template panel.
4. To test an updated build: **Plugins → Sigurna tačka Digital → Deactivate →
   Delete**, then repeat step 2 with the newly rebuilt ZIP. The Page you
   created keeps its content, slug, and template assignment.
5. Playground state does not persist by default between page reloads of the
   Playground app itself (as opposed to the WordPress site running inside
   it); use its **Export** action first if you want to keep a given test site.

   To test modules in Playground, open **Edukativni moduli**, create the
   initial drafts using **Kreiraj početne module**, then edit and publish a
   test module. Use the REST API routes below to check that drafts and
   password-protected modules remain absent. Repeat the initialisation to
   confirm existing modules are skipped. Do not use a production site for
   these tests.

## 6. Updating the app

1. Make changes in the repository and run `npm run package:plugin` again.
2. In **Plugins**, deactivate and delete the existing
   "Sigurna tačka Digital" plugin (this does not delete the Page you
   created).
3. Upload and activate the newly built ZIP.
4. The existing Page keeps its template assignment, slug, and content; no
   page needs to be recreated.

## 7. Deactivating / restoring a normal page

1. In the Template panel/dropdown on the app Page, switch back to
   **Default template** (or another theme template).
2. Deactivating or deleting the plugin also stops the custom template from
   being applied; WordPress falls back to the theme's normal template for
   that page, which will then render using the theme's regular header,
   footer, and content area.

## 8. Known environment constraints (as reported)

- WordPress 7.1.5, PHP 8.4.28, installed via the Upload Plugin flow.
- No cPanel, FTP, or server-side Node.js access, so the build must happen
  locally (per section 1) before uploading the ZIP.
- No rewrite rules or `.htaccess` changes are required or made by this
  plugin; all in-app routes are client-side hash routes served from the
  single app page.

## 9. Educational modules

Administrators can manage modules in **Edukativni moduli**. The
**Kreiraj početne module** button creates the six existing modules as drafts;
it does not publish them. Repeating the action skips seeded and matching
modules, including trashed ones, without overwriting edits. Nothing is created
on activation. Edit a draft's title, slug, description, optional video, icon
and positive order, then use WordPress's Publish control. Changing the slug
changes the module's application URL. Module data remains when the plugin is
updated or deactivated.

Video may be blank or an HTTPS YouTube URL in one of these forms (with an
11-character video ID): `https://www.youtube.com/watch?v=VIDEO_ID`,
`https://youtu.be/VIDEO_ID`, or `https://www.youtube.com/embed/VIDEO_ID`.
The non-`www` youtube.com host is also supported.

## 10. Read-only API

Use the site's WordPress REST API base URL (normally `/wp-json/`; on sites
without pretty permalinks use WordPress's `?rest_route=` form):

- `sigurna-tacka/v1/modules`
- `sigurna-tacka/v1/modules/licne-granice`

When displaying a URL from PHP, use WordPress to generate it, for example
`esc_url( rest_url( 'sigurna-tacka/v1/modules' ) )`.

The list response is:

```json
{"items":[{"id":123,"slug":"licne-granice","title":"Lične granice","description":"...","videoUrl":"","iconKey":"shield","order":3}],"total":1}
```

The detail route returns the same object without the list wrapper. Both routes
are public and read-only; only published modules without passwords are exposed,
even to logged-in administrators. An unknown or non-public slug returns 404;
an empty list returns `{"items":[],"total":0}`. Results are ordered by order,
then ID. Missing descriptions and video URLs are empty strings, and missing or
invalid icons fall back to `eye`.

The app page supplies an `application/json` configuration element generated
with WordPress `rest_url()`. It contains the collection URL and a detail URL
template, so both pretty permalinks and `rest_route` URLs work without
hardcoded domains. The frontend fetches published content without a login or
nonce and uses `cache: "no-store"`; module endpoints also send no-store cache
headers. Verify that any external hosting, reverse proxy, or CDN respects
these headers. No CORS settings are changed.

Publishing a module makes it available to the app through the API. Drafts are
not shown; an empty collection displays the existing unavailable-content
message. If the collection cannot be loaded on a detail page, the detail
remains usable without a progress label.

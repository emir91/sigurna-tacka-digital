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
npm run test:qr         # QR URL cleanup, confirmation and retry checks
```

`package:plugin` stops on the first failure (lint, typecheck, or build), and
validates that every asset referenced by the build manifest exists before
zipping. The resulting ZIP contains a single `sigurna-tacka-digital/` folder
at its root, ready for WordPress's plugin uploader.

With PHP installed, `php tests/modules-test.php` also runs focused module
validation and API contract checks using WordPress mocks, not a WordPress
installation. `php tests/qr-visits-test.php` checks QR confirmation logic with
a simulated database; it does not test actual database transactions or races.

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
environment.** The app's base styles are scoped to the app body class and
root, but theme and plugin styles remain loaded and can still override them,
especially with highly specific or `!important` rules. Standard WordPress hooks
and the admin bar remain in place. If conflicts persist, inspect the loaded
styles and handles before making a targeted change; no theme styles are
automatically dequeued.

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

In **Tip modula**, choose **Edukativni sadržaj** (the default for existing
modules) or **Podrška**. A support module's card opens the existing support
categories; its direct module URL also redirects there. Video and PDF controls
are hidden for support modules, but their saved selections are retained if the
type is changed back. Support modules are excluded from educational detail
page progress.
To verify, save a published module as **Podrška**, check its card and direct
detail URL both open the support categories, and use browser Back to confirm
the redirect replaced the detail entry. Switch it back to **Edukativni
sadržaj** and verify its saved video and PDF selections remain available.

Video may be blank or an HTTPS YouTube URL in one of these forms (with an
11-character video ID): `https://www.youtube.com/watch?v=VIDEO_ID`,
`https://youtu.be/VIDEO_ID`, or `https://www.youtube.com/embed/VIDEO_ID`.
The non-`www` youtube.com host is also supported.

Alternatively, in **Izvor videa** select **Media Library**, choose **Odaberi
video**, select an existing MP4, WebM or Ogg video, and save or publish the
module. Open the published module and verify playback in the target browsers.
**Ukloni video** clears the module's selection on save; it does not delete the
library file. Selecting a different source preserves the other source's saved
selection. Existing modules continue to use YouTube until the source is
changed. Deleted or unavailable attachments display the missing-video state;
playback and browser codec support must be verified with the actual file.

For an optional workbook, choose **Odaberi PDF** under **PDF radna sveska**,
select a PDF from the Media Library, and save or publish the module. Check the
download link on the published module page. **Ukloni PDF** unlinks it on save;
it never deletes the library file. Missing or deleted attachments do not show
a link. Browser download behavior can depend on the file host and browser.

## 10. Read-only API

Use the site's WordPress REST API base URL (normally `/wp-json/`; on sites
without pretty permalinks use WordPress's `?rest_route=` form):

- `sigurna-tacka/v1/modules`
- `sigurna-tacka/v1/modules/licne-granice`

When displaying a URL from PHP, use WordPress to generate it, for example
`esc_url( rest_url( 'sigurna-tacka/v1/modules' ) )`.

The list response is:

```json
{"items":[{"id":123,"slug":"licne-granice","title":"Lične granice","description":"...","moduleType":"educational","videoUrl":"","videoSource":"youtube","videoMimeType":"","workbook":null,"iconKey":"shield","order":3}],"total":1}
```

The detail route returns the same object without the list wrapper. Both routes
are public and read-only; only published modules without passwords are exposed,
even to logged-in administrators. An unknown or non-public slug returns 404;
an empty list returns `{"items":[],"total":0}`. Results are ordered by order,
then ID. Missing descriptions and video URLs are empty strings, and missing or
invalid icons fall back to `eye`.
`moduleType` is `educational` or `support`; older responses without it are
treated as educational.
`videoSource` is `youtube`, `media`, or `none` for invalid stored source
metadata. `videoUrl` is the effective YouTube or server-resolved attachment
URL; `videoMimeType` is set for available Media Library videos. Missing
attachments return empty URL and MIME fields, without falling back to YouTube.
`workbook` is either `null` or an object containing the Media Library PDF's
`url` and `filename`. Older responses without this field remain supported.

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

## 11. QR visits

In **Tools → QR posjete**, an administrator selects a published, unprotected
Page assigned the app template. The screen displays the stable entry URL,
all-time, today and selected date-range totals, and a paginated daily table.
Dates use **Europe/Sarajevo**. Counts are visits through the QR link, not
unique people or verified physical scans; deliberate repeated arrivals can
increase the count. The entry URL is generated from `home_url()` with
`?std_qr=letak`; it does not change if the selected page changes. Ordinary
query parameters are preserved on the redirect, but WordPress routing
parameters and QR parameters cannot override the configured page.

To export daily aggregates, enter the desired **Od** and **Do** dates on the
QR posjete screen and select **Preuzmi CSV**. The download includes every
day with visits in the inclusive range, regardless of the displayed table
page. Dates are in Europe/Sarajevo; no tokens or individual records are
exported. An empty range produces only the CSV header.

An entry GET creates a random token valid for 15 minutes and redirects to the
selected page with `std_qr_token` in the URL. Only a hash and timestamps are
stored. No count is added until a confirmation succeeds. Normal page loads
and HEAD requests do not create tokens. Configuration or storage errors
return an unavailable response. No IP addresses, user agents, cookies, user
IDs or fingerprints are collected by this feature.

The public `POST` endpoint generated by `rest_url('sigurna-tacka/v1/qr/confirm')`
accepts JSON `{"token":"<token>"}` without authentication. A successful or
already-confirmed, unexpired token returns `{"success":true}` (HTTP 200);
invalid or expired tokens return a generic HTTP 400 error, and storage
failures return HTTP 503. Confirmation locks the token and updates the daily
aggregate in the same InnoDB transaction. Tokens are eligible for removal
at expiration by hourly WordPress cron; actual cleanup can be delayed if
cron is disabled or the site receives no traffic. Aggregates survive plugin
updates and deactivation; deactivation unschedules cleanup. The migration
requires InnoDB, transaction support and table-creation permissions. If
these are unavailable, the feature fails closed and an admin notice appears.

The app's JSON configuration includes `qrConfirmUrl`, generated with
`rest_url()` for pretty and plain permalinks. On startup, the app removes the
token from the address while preserving other parameters, the hash and
history state, then confirms it after mounting. Network or server failures
are retried once with the same token; invalid or expired tokens are not
retried. Confirmation never blocks the app. No token is stored in browser
storage.

Exclude the QR entry (`std_qr=letak`), token-bearing destination pages
(`std_qr_token`) and confirmation endpoint from hosting, reverse-proxy and
CDN caches, including cache rules that ignore query strings. The plugin sends
no-store headers, but external cache behavior must be verified. Server access
logs and infrastructure outside this plugin may independently record token
URLs; configure their retention and access appropriately.

### Manual Playground checklist

1. Install the rebuilt ZIP, publish an app-template page, then select it in
   **Tools → QR posjete**. Note today's total.
2. Open the displayed entry URL. After the app loads, verify the total
   increases by one and the token is no longer visible in the address.
3. Refresh the app and navigate between its screens; verify the total does
   not increase.
4. Open the entry URL again and verify one further visit is counted.
5. Open the app directly without a token and verify the total does not
   increase. Test both permalink formats in an environment with real InnoDB
   transactions.

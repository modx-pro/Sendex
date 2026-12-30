# Sendex

Sendex runs email newsletters in MODX Revolution: subscribers, a send queue, and a front-end form.

**Requirements:** PHP 7.4–8.5, MODX Revolution 2.8+ or 3.x (ExtJS manager).

## MODX 3 compatibility

Sendex keeps global `sx*` xPDO models (not `MODX\Revolution\sx*`). The integration CI verifies MODX **2.8.8** and **3.2.4**: transport install and reinstall, mgr menu (legacy `modAction` on 2.x, `namespace` + `action` on 3.x), Phinx migrations, `sx*` class map, connector bootstrap and mgr processors. The ExtJS manager UI itself is checked manually.

Build/package notes:

- `_build/build.transport.php` registers `PKG_ASSETS_PATH` and skips `build.model.php` on MODX 3 (xPDO 3 schema generator would rewrite maps to `sendex\sx*`).
- Mgr menu uses legacy `modAction` on MODX 2 and `modMenu.action` + `namespace` on MODX 3.
- `core/components/sendex/bootstrap.php` — shared init for connector, mgr, and cron (autoload + processor base aliases).
- `sxModxCompat` / `sxUserProfile` — MODX 2/3 boundary for mail, parser, registry, and user/profile placeholders.

## Features

- Newsletters and subscribers in the manager
- Add users one by one, from a MODX user group (active and unblocked accounts only), or import a list of email addresses in bulk
- Guest subscribe with email confirmation; authenticated users subscribe directly
- Prefetch-safe confirmation form (GET renders it, POST subscribes) and unsubscribe form (GET renders it unless `sendex_unsubscribe_require_confirm` is disabled)
- RFC 8058 `List-Unsubscribe` headers with one-click unsubscribe for supporting mail clients when the unsubscribe URL is HTTPS
- Dedicated manager ACL permissions (`sendex_view` / `sendex_manage` / `sendex_send` / `sendex_export`) with a legacy fallback
- Guest rows with the same email merge onto a new/activated `modUser` (no second subscriber row)
- Queue letters; send one, send all, or flush via cron
- Batched manager sending with a progress bar and Cancel button
- Export subscriber emails as CSV (paged)
- English and Russian lexicons

## Install

Install the transport package through Package Management, or build one from `_build/`.

### Database migrations (Phinx)

Schema changes ship as Phinx migrations (same pattern as MiniShop3):

- Config: `core/components/sendex/phinx.php`
- Migrations: `core/components/sendex/migrations/`
- Metadata table: `{table_prefix}sendex_migrations`

Current upgrade chain:

1. `20260724120000_initial_schema.php`
2. `20260724120100_subscriber_unique_email.php`
3. `20260724130000_innodb_queue_subscriber_link.php`
4. `20260725123000_purge_orphan_queue_rows.php`
5. `20260725170000_subscriber_user_id_index.php`
6. `20260725190000_add_queue_claim_fields.php`
7. `20260725191000_convert_sendex_tables_to_utf8mb4.php`
8. `20260725192000_normalize_subscriber_email_collation.php`
9. `20260726120000_expand_subscriber_code_length.php`
10. `20261207120000_add_queue_claim_token.php`

Before building the transport package, install runtime deps into the component:

```
cd core/components/sendex
composer install --no-dev
cd ../../..
php _build/build.transport.php
```

On install/upgrade the `migrations` resolver runs `phinx migrate`. If a migration fails, the resolver logs an explicit Sendex migration error and returns a package-resolver failure (installation/upgrade is incomplete). Check the MODX package manager/setup log, fix the cause (missing `core/components/sendex/vendor/autoload.php`, missing/invalid `phinx.php`, DB permissions, or migration error), then rerun package install/upgrade. The schema may remain incomplete until migrations succeed. CLI on a live site:

```
cd core/components/sendex
composer install --no-dev
vendor/bin/phinx migrate -c phinx.php
```

Root `composer.json` is for the test and static-analysis tooling (PHPUnit, PHPCS, PHPStan) only.

### Uninstall / clean reinstall

Uninstalling the package **keeps** the `sendex_*` tables and their data: the uninstall resolver logs "Database tables are preserved during uninstall". The `{table_prefix}sendex_migrations` metadata table is preserved as well, without a separate log message. Reinstalling on top of them is safe: Phinx sees the recorded migrations and leaves the schema alone.

To start from an empty schema, back up first and then drop **both** the `sendex_*` tables and `{table_prefix}sendex_migrations` (or truncate the metadata table). If you drop only the data tables, Phinx still considers every migration applied and the install will not recreate them.

### Upgrading from 1.x (#166)

`BUILD_CHUNK_UPDATE` is `false`, so the transport never overwrites existing chunks. On upgrade the migrations resolver replaces the stock `tpl.Sendex.subscribe.auth`, `tpl.Sendex.subscribe.guest`, and `tpl.Sendex.unsubscribe` chunks with the current CSRF-aware versions **only when their content still matches one of the four known pre-CSRF 1.x stock variants** (1.1.4-era plain form, AJAX widget with `newsletter_id`/`widget_key`, initial AJAX widget, oldest form-wrapping variant; compared whitespace-insensitively). Customized chunks are left untouched; the resolver logs a warning telling you to add the hidden CSRF field or disable protection. On sites upgraded from 1.x this means a stock chunk that was edited earlier is treated as custom and is not refreshed automatically.

CSRF (`sendex_csrf_protect`) is still force-enabled on every upgrade for security (#129). If you keep a custom form chunk, add the hidden field:

```html
<input type="hidden" name="sendex_csrf" value="[[+csrf_token]]">
```

or explicitly disable protection with `&csrfProtect=`0`` / `sendex_csrf_protect=0` (re-set it after each upgrade).

## Manager permissions (ACL)

The package installs `SendexPolicyTemplate` with four dedicated permissions and a ready-to-use `SendexPolicy`:

| Permission | Gates |
| --- | --- |
| `sendex_view` | Manager menu and read processors (newsletters, subscribers, queue) |
| `sendex_manage` | Create, edit and remove newsletters, subscribers and queue rows |
| `sendex_send` | Send newsletters and queued email |
| `sendex_export` | Export subscriber data |

Assign the policy to a user group in the manager ACL, or create your own policy from the template. On install and upgrade the resolver maps existing manager policies onto the new permissions: `sendex_view` from `view_document` or `view_sendex`; `sendex_manage` from `edit_document`, `new_document` or `edit_sendex`; `sendex_send` from `edit_document` or `send_sendex`; `sendex_export` from `edit_document` (Administrator always gets all four). Existing managers are therefore not locked out, but review the result afterwards, because groups that could send before keep `sendex_send`. Upgrades never overwrite manager changes to the Sendex policy itself. Until the user's policy carries a Sendex permission, processors fall back to `view_document` for reads and `edit_document` for writes, sending and export.

## Front-end

```
[[!Sendex? &id=`1`]]
```

| Property | Default | Purpose |
| --- | --- | --- |
| `id` | — | Newsletter ID |
| `showInactive` | `false` | Show the form when the newsletter is disabled |
| `msgClass` | `active` | CSS class for `[[+class]]` |
| `tplSubscribeAuth` | `tpl.Sendex.subscribe.auth` | Chunk for logged-in users |
| `tplSubscribeGuest` | `tpl.Sendex.subscribe.guest` | Chunk for guests |
| `tplUnsubscribe` | `tpl.Sendex.unsubscribe` | Unsubscribe chunk |
| `tplConfirm` | `tpl.Sendex.confirm` | Chunk with the confirmation form shown when a confirm link is opened with GET (only the form's POST subscribes) |
| `tplActivate` | `tpl.Sendex.activate` | Confirmation email chunk |
| `confirmEmail` | system `sendex_confirm_email` (default `1`) | Guest flow: `1` = confirm link by email; `0` = subscribe immediately |
| `confirmRateLimit` | system `sendex_confirm_rate_limit` (default `60`) | Seconds between confirmation emails per address and newsletter, plus a per-IP window that is also scoped by newsletter; `0` disables |
| `csrfProtect` | system `sendex_csrf_protect` (default `1`) | Validate the `sendex_csrf` token on subscribe/unsubscribe |
| `sendex_unsubscribe_require_confirm` | system `sendex_unsubscribe_require_confirm` (default `1`) | Per-widget override: require the confirmation form for GET unsubscribe links; empty = system setting |
| `loadJs` | `1` | Register `assets/components/sendex/js/web/sendex.js` for AJAX forms |
| `widgetKey` | *(empty)* | Optional key when several `[[!Sendex]]` widgets share one page; must match hidden `sendex_widget_key` in the form |
| `linkTTL` | `1800` | Lifetime of the subscription confirmation link, in seconds |

When `confirmEmail` is off, guest addresses are saved without a confirmation message. Typos and spam signups are harder to catch; use only when you accept that tradeoff.

Confirmation rate limiting reads the visitor address from `$_SERVER['REMOTE_ADDR']`. Behind a reverse proxy or CDN that value is the proxy address, so all visitors share one IP window (per newsletter) and one visitor can exhaust it. Restore the real client address in the web server (Apache `mod_remoteip`, nginx `real_ip` with `set_real_ip_from`) or raise/disable the limit; Sendex does not trust `X-Forwarded-For` itself because clients can forge it.

Several widgets on one page need distinct `&widgetKey=` values (for example `instant` vs `confirm`) so AJAX POST is handled only by the matching snippet instance. Email confirm/unsubscribe links omit `sendex_widget_key`; keep one snippet on the landing page without `widgetKey` to handle those URLs.

### Confirming a subscription

The confirmation link from the activation email (`sx_action=confirm&hash=...`) does not subscribe on a plain GET: mail scanners prefetch links at delivery time, so the snippet renders the `tpl.Sendex.confirm` form and only its POST consumes the hash and completes the subscription — the same prefetch-safe pattern as email unsubscribe. Custom pages need nothing extra beyond keeping one snippet instance (without `widgetKey`) on the landing page to handle the link.

### AJAX subscribe / unsubscribe (#42)

Default chunks include `data-sendex-*` hooks; the snippet registers `sendex.js`, which submits forms via `fetch` and swaps the widget without a full page reload. The server answers with JSON `{success, message, html}`.

Minimal page markup:

```html
[[!Sendex? &id=`1`]]
```

Guest chunk structure (for custom templates):

```html
<div class="sendex-widget" data-sendex-widget data-sendex-newsletter-id="[[+id]]">
  <p class="sendex-message [[+class]]" data-sendex-message><b>[[+message]]</b></p>
  <form action="" method="post" data-sendex-form>
    <input type="hidden" name="sx_action" value="subscribe">
    <input type="hidden" name="newsletter_id" value="[[+id]]">
    [[+widget_key:notempty=`<input type="hidden" name="sendex_widget_key" value="[[+widget_key]]">`]]
    [[+csrf_token:notempty=`<input type="hidden" name="sendex_csrf" value="[[+csrf_token]]">`]]
    <input type="email" name="email" required>
    <button type="submit">Subscribe</button>
  </form>
</div>
```

Set `&loadJs=0` if you ship your own JS but keep the same JSON contract (`X-Requested-With: XMLHttpRequest` or `ajax=1`).

### Guest email vs existing User (#39)

Policy: **merge**, not block.

1. Anonymous confirm / `subscribe()` resolves `modUser` by profile email and stores `user_id` (see `#54`).
2. Unique key `(newsletter_id, email)` prevents a guest+user duplicate row.
3. If a guest subscribed first and the account is created later, the Sendex plugin merges on `OnUserActivate` and `OnUserSave`: guest rows with that email get `user_id` set. Merge does not run on `OnBeforeUserActivate` (cancelled activation must not attach guests). Reinstall/upgrade the package so the plugin events are registered.

Logged-in `isSubscribed($userId)` also matches a still-guest row by profile email, so the form shows unsubscribe without waiting for merge.

### Unsubscribe from email (#56)

The page must call `[[!Sendex? &id=...]]` (any newsletter id is fine). Query params:

| Param | Required | Meaning |
| --- | --- | --- |
| `sx_action` | yes | `unsubscribe` |
| `code` | yes | `sxSubscriber.code` |
| `newsletter_id` | no | Same as newsletter id; avoids confusion with MODX resource `id`. Snippet resolves the owner newsletter from `code` if the snippet `&id` differs. |

Default letter template uses `[[+unsubscribe_url]]` (built at send time via `makeUrl` on `sendex_unsubscribe_page` or `site_start`). Do **not** nest `[[++site_start]]` inside `[[~…]]` — that becomes `[[~[[57]]]]` and logs "Bad link tag".

By default a plain GET on this link only renders the confirmation form: mail link scanners (Safe Links, Mimecast) open links in advance and must not unsubscribe the recipient. The subscriber is removed after the form is submitted. Set `sendex_unsubscribe_require_confirm` to `No` to restore immediate unsubscribe on GET.

Letters also carry RFC 8058 headers: `List-Unsubscribe` with the same URL, and `List-Unsubscribe-Post: List-Unsubscribe=One-Click` when the unsubscribe URL is HTTPS. Mail clients that support one-click send a POST to that URL and unsubscribe without opening the page.

## System settings

Packaged in **System → System Settings**, namespace `sendex`, area "Main":

| Setting | Default | Purpose |
| --- | --- | --- |
| `sendex_export_fields` | `email` | Comma-separated CSV export columns: `id`, `user_id`, `email`, `username`, `fullname`, `phone`, `mobilephone` |
| `sendex_hide_export_button` | `No` | Hide the subscriber export button (it is also hidden without `sendex_export` permission; legacy fallback applies) |
| `sendex_confirm_email` | `Yes` | Guest subscribe requires email confirmation |
| `sendex_confirm_rate_limit` | `60` | Seconds between confirmation emails per address and newsletter, plus a per-IP window that is also scoped by newsletter; `0` disables |
| `sendex_confirm_rate_limit_adopted` | `No` | Internal marker set by the settings resolver once the 60s default has been materialized, so a deliberately disabled limit (`0`) is not re-enabled on later upgrades. Do not edit manually |
| `sendex_csrf_protect` | `Yes` | Validate the front-end `sendex_csrf` token |
| `sendex_unsubscribe_require_confirm` | `Yes` | A plain GET unsubscribe link only shows the confirmation form |
| `sendex_queue_max_attempts` | `5` | Send attempts per queue email before it is dropped; `0` = unlimited (not recommended) |
| `sendex_queue_limit` | `100` | Rows per cron run / manager send batch |
| `sendex_unsubscribe_page` | `0` | Resource ID for unsubscribe links; `0` = site start page |

Every package upgrade forces `sendex_csrf_protect` back to `Yes` for security (#129); if you intentionally disable it, set it to `No` again afterwards. Keeping the hidden `sendex_csrf` field in custom forms is harmless: the stock chunks render it only when a token exists.

## Cron

Process the queue from the site root (or adjust the path):

```
php core/components/sendex/cron/send.php
```

If the MODX core is outside the web root, pass the config path explicitly:

```
php core/components/sendex/cron/send.php /path/to/config.core.php
# or
MODX_CONFIG_CORE=/path/to/config.core.php php core/components/sendex/cron/send.php
```

Set the batch size with the `sendex_queue_limit` system setting (default `100`). The same limit bounds one manager send batch: the manager keeps requesting batches with a progress bar until the queue is empty (Cancel stops after the current batch). An empty, zero or negative value falls back to the default `100`, so the setting cannot make a run unbounded.

## Tests

```
composer install
composer test
composer test:coverage   # needs phpdbg
```

Unit tests use lightweight MODX/xPDO stubs (no MODX install). Coverage includes subscription/confirm flows, queue lifecycle events, queue claim, group subscribe, ACL contracts, frontend snippet contracts, and mail header sanitization. CI runs `php -l` and PHPUnit on PHP 7.4–8.5; PHPCS + PHPCompatibility and PHPStan (model layer and mgr processors) run on PHP 8.2; the PHPUnit matrix variant with pcov uploads Clover coverage and prints the line-coverage percentage in the run summary (report-only, no threshold gate), and ESLint runs on Node 20. PHPCS runs twice: `phpcs.xml` guards the PHP 7.4 floor and `phpcs-php8.xml` guards the PHP 8.0–8.5 ceiling with warnings enabled.

Real integration scenarios run in a dedicated CI job on MODX 2.8.8 (PHP 8.1) and MODX 3.2.4 (PHP 8.2): build the transport, install and reinstall it, upgrade 1.1.3 / 2.0.2 fixtures, call every manager connector action, and deliver the queue through `cron/send.php` with SMTP interception and a Sendex deprecation/error log gate. Use `MODX_VERSION=2.8.8 .github/scripts/integration.sh` locally with a disposable MySQL and a downloaded MODX zip.

## Plugin events

Event names are registered in the transport package (`BUILD_EVENT_UPDATE`); reinstall or upgrade so they appear under System Events. `invokeEvent` by name works even before that.

### Subscribe / unsubscribe

| Event | When | Cancel |
| --- | --- | --- |
| `sxOnBeforeSubscribe` | Before creating a subscriber | Yes |
| `sxOnSubscribe` | After a successful save | No |
| `sxOnBeforeUnsubscribe` | Before removing a subscriber | Yes |
| `sxOnUnsubscribe` | After a successful remove | No |

Params: `newsletter`, `newsletter_id`, `user_id`, `email`, `subscriber`, `source` (`snippet`\|`ajax`\|`confirm`\|`mgr`\|`guest`). Unsubscribe also passes `code`.

### Queue lifecycle

| Event | When | Cancel |
| --- | --- | --- |
| `sxOnBeforeAddQueues` | Before building queue rows | Yes (abort batch) |
| `sxOnAddQueues` | After rows created | No |
| `sxOnBeforeQueueSend` | Before sending one row (after claim) | Yes (skip, no requeue); may mutate `message` |
| `sxOnQueueSend` | After successful send | No |
| `sxOnQueueSendFailed` | After mail failure + requeue | No |
| `sxOnQueueFlushComplete` | After `flush` batch | No |

`sxOnBeforeAddQueues` receives the full `subscribers` list (and may mutate it) when a plugin is registered for the event; without listeners the list is streamed in batches. `flush` returns `sent`/`skipped`/`failed`/`remaining`; the manager loops batches while `remaining > 0`. A throwing `sxOnQueueSend` handler is logged and ignored — the letter has already gone out, so it never requeues the row.

### Listens to (plugin.sendex.php)

| MODX event | Behavior |
| --- | --- |
| `OnManagerPageInit` | Mgr CSS |
| `OnUserActivate` / `OnUserSave` | Merge guest rows onto user by email |
| `OnBeforeUserActivate` | Not used (cancelled activation must not merge) |

Cancel a Before event with `$modx->event->output('error message');`. Already-subscribed / missing or mismatched code paths are no-ops and do not fire subscribe events.

## Docs

- [Documentation](https://docs.modx.pro/komponentyi/sendex)
- [Issues](https://github.com/modx-pro/Sendex/issues)

## License

GPL-2.0-or-later. See [LICENSE](LICENSE).

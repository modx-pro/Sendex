--------------------
Sendex
--------------------
Author: Vasily Naumkin <bezumkin@yandex.ru>
--------------------

Sendex runs email newsletters in MODX Revolution: subscribers, a send
queue, and a front-end form.

Requires PHP 7.4–8.5 and MODX Revolution 2.8+ or 3.x.

Build note: before php _build/build.transport.php, run
  cd core/components/sendex && composer install --no-dev
so Phinx is packaged under vendor/ for install-time migrations.
If a migration fails during install/upgrade, check the MODX package manager
log for the Sendex migration error, fix the cause, and rerun install/upgrade;
the schema may remain incomplete until migrations succeed.

Features:
- Newsletters and subscribers in the manager
- Add users one by one or from a MODX user group (active and unblocked
  accounts only)
- Guest subscribe with email confirmation; authenticated users subscribe
  directly
- Guest rows with the same email merge onto a new/activated user
- Queue letters; send one, send all, or flush via cron
- Batched manager sending with a progress bar and Cancel button
- Export subscriber emails as CSV (paged)
- English and Russian lexicons

Front-end snippet:
[[!Sendex? &id=`1`]]

Guest form chunks should keep the hidden sendex_csrf field: CSRF protection is
enabled by default. Or disable it with sendex_csrf_protect=0 / &csrfProtect=`0`
(re-set after every upgrade).

Snippet properties:
  id                Newsletter id (required)
  showInactive      false    Show the form when the newsletter is disabled
  msgClass          active   CSS class for [[+class]]
  tplSubscribeAuth  tpl.Sendex.subscribe.auth
  tplSubscribeGuest tpl.Sendex.subscribe.guest
  tplUnsubscribe    tpl.Sendex.unsubscribe
  tplConfirm        tpl.Sendex.confirm
  tplActivate       tpl.Sendex.activate
  confirmEmail      system sendex_confirm_email (default 1)
  confirmRateLimit  system sendex_confirm_rate_limit (default 60)
  csrfProtect       system sendex_csrf_protect (default 1)
  sendex_unsubscribe_require_confirm  system sendex_unsubscribe_require_confirm (default 1)
  loadJs            1        Register the frontend sendex.js
  widgetKey         (empty)  Scope a widget on multi-widget pages
  linkTTL           1800     Confirmation link lifetime, seconds
An empty packaged default falls back to the matching system setting.

System settings (System -> System Settings, namespace sendex):
  sendex_export_fields            email
      CSV export columns: id, user_id, email, username, fullname, phone,
      mobilephone
  sendex_hide_export_button       No
      Hide the subscriber export button
  sendex_confirm_email           Yes
      Guest subscribe requires email confirmation
  sendex_confirm_rate_limit      60
      Seconds between confirmation emails per address and newsletter, plus a
      per-IP window (also per newsletter); 0 disables. The IP window uses
      REMOTE_ADDR: behind a proxy/CDN restore the real client address in the
      web server (mod_remoteip / real_ip); X-Forwarded-For is not trusted.
  sendex_csrf_protect            Yes
      Validate the front-end sendex_csrf token
  sendex_unsubscribe_require_confirm  Yes
      A plain GET unsubscribe link only shows the confirmation form
  sendex_queue_max_attempts      5
      Send attempts per queue email before it is dropped; 0 = unlimited
  sendex_queue_limit            100
      Rows per cron run / manager send batch
  sendex_unsubscribe_page       0
      Resource id for unsubscribe links; 0 = site start page

Cron (from the site root, or adjust the path):
php core/components/sendex/cron/send.php

If MODX core is outside the web root, pass config.core.php explicitly:
php /path/to/core/components/sendex/cron/send.php /path/to/config.core.php
# or:
MODX_CONFIG_CORE=/path/to/config.core.php php /path/to/core/components/sendex/cron/send.php

Manager permissions:
Sendex installs SendexPolicyTemplate with sendex_view, sendex_manage,
sendex_send and sendex_export, plus a SendexPolicy. Assign the policy to a
user group in the manager ACL, or create your own policy from the template.
Install and upgrades map the old permissions onto the new ones:
  view_document/view_sendex        -> sendex_view
  edit_document/new_document/edit_sendex -> sendex_manage
  edit_document/send_sendex        -> sendex_send
  edit_document                    -> sendex_export
Administrator gets all four, so nobody is locked out; review the result
afterwards, because groups that could send before keep sendex_send.
Upgrades never overwrite manager changes to the Sendex policy. The legacy
fallback stays active while the user's own policy has no Sendex permission.

Uninstall keeps the sendex_* tables and the {table_prefix}sendex_migrations
table. To start clean, drop both (or truncate the migrations table): dropping
only the data tables makes Phinx skip their recreation on reinstall.

Documentation:
https://docs.modx.pro/komponentyi/sendex

Issues:
https://github.com/modx-pro/Sendex/issues

License: GPL-2.0-or-later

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

Guest form chunks must keep the hidden sendex_csrf field: CSRF protection is
enabled by default. Or disable it with sendex_csrf_protect=0 / &csrfProtect=`0`
(re-set after every upgrade).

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
Upgrades grant the new permissions to manager policies that already had the
equivalent view/edit access (Administrator gets all four), so nobody is
locked out; review the result afterwards, because groups that could send
before keep sendex_send.

Uninstall keeps the sendex_* tables and the {prefix}sendex_migrations table.
To start clean, drop both (or truncate the migrations table): dropping only
the data tables makes Phinx skip their recreation on reinstall.

Documentation:
https://docs.modx.pro/komponentyi/sendex

Issues:
https://github.com/modx-pro/Sendex/issues

License: GPL-2.0

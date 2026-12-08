--------------------
Sendex
--------------------
Author: Vasily Naumkin <bezumkin@yandex.ru>
--------------------

Sendex runs email newsletters in MODX Revolution: subscribers, a send
queue, and a front-end form.

Requires PHP 7.4–8.4 and MODX Revolution 2.x.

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
- Queue letters; send one, send all, or flush via cron
- Export subscriber emails

Front-end snippet:
[[!Sendex? &id=`1`]]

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
Upgrades grant the new permissions to groups that already had Sendex manager
access so nobody is locked out; review the result afterwards, because groups
that could send before keep sendex_send.

Documentation:
https://docs.modx.pro/komponentyi/sendex

Issues:
https://github.com/modx-pro/Sendex/issues

License: GPL-2.0

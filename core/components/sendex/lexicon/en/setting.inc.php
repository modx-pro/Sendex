<?php

$_lang['area_sendex_main'] = 'Main';

$_lang['setting_sendex_export_fields'] = 'Fields for export';
$_lang['setting_sendex_export_fields_desc'] = 'Enter fields separated by commas. Available values:'
    . ' id,user_id,email,username,fullname,phone,mobilephone';
$_lang['setting_sendex_hide_export_button'] = 'Hide export button';
$_lang['setting_sendex_hide_export_button_desc'] = 'Disables the button to export the list of email'
    . ' addresses in the mailing list';
$_lang['setting_sendex_confirm_email'] = 'Require guest email confirmation';
$_lang['setting_sendex_confirm_email_desc'] = 'When enabled, guests must confirm subscription via email link. '
    . 'When disabled, guest emails are subscribed immediately (higher risk of invalid addresses).';
$_lang['setting_sendex_confirm_rate_limit'] = 'Confirm email rate limit (seconds)';
$_lang['setting_sendex_confirm_rate_limit_desc'] = 'Maximum one confirmation email per address and newsletter in this window, '
    . 'plus a per-IP limit. Set 0 to disable rate limiting.';
$_lang['setting_sendex_confirm_rate_limit_adopted'] = 'Confirm rate limit default adopted (internal)';
$_lang['setting_sendex_confirm_rate_limit_adopted_desc'] = 'Internal marker set by the settings resolver once the 60s default has been materialized; '
    . 'prevents re-enabling a deliberately disabled rate limit (0) on later upgrades. Do not edit manually.';
$_lang['setting_sendex_csrf_protect'] = 'Enable frontend CSRF protection';
$_lang['setting_sendex_csrf_protect_desc'] = 'Adds a CSRF token to subscribe/unsubscribe forms and validates it in snippet/AJAX requests. '
    . 'Enabled by default; custom form chunks must include the sendex_csrf hidden field.';
$_lang['setting_sendex_unsubscribe_require_confirm'] = 'Confirm unsubscribe from email links';
$_lang['setting_sendex_unsubscribe_require_confirm_desc'] = 'When enabled, opening the unsubscribe link from a letter only shows a confirmation form; '
    . 'the subscriber is removed after the form is submitted. Protects against mail link scanners that open links automatically. '
    . 'One-click unsubscribe (RFC 8058) sent by mail clients is not affected.';
$_lang['setting_sendex_queue_max_attempts'] = 'Maximum queue send attempts';
$_lang['setting_sendex_queue_max_attempts_desc'] = 'How many times cron may retry one queue email after a send error. 0 disables the limit (not recommended). After the limit is reached the queue row is removed and the failure is logged.';
$_lang['setting_sendex_queue_limit'] = 'Queue batch size';
$_lang['setting_sendex_queue_limit_desc'] = 'How many queue emails cron or one manager send batch processes at a time. Default 100.';
$_lang['setting_sendex_unsubscribe_page'] = 'Unsubscribe page';
$_lang['setting_sendex_unsubscribe_page_desc'] = 'ID of the resource that handles unsubscribe links. 0 uses the site start page.';

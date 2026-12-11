<?php

$_lang['sendex_prop_id'] = 'Id of newsletter.';
$_lang['sendex_prop_showInactive'] = 'Show inactive newsletters?';
$_lang['sendex_prop_msgClass'] = 'CSS class added to the widget message.';

$_lang['sendex_prop_tplSubscribeAuth'] = 'Chunk with subscribe form for authenticated users.';
$_lang['sendex_prop_tplSubscribeGuest'] = 'Chunk with subscribe form for anonymous users.';
$_lang['sendex_prop_tplUnsubscribe'] = 'Chunk with unsubscribe form.';
$_lang['sendex_prop_tplConfirm'] = 'Chunk with the subscription confirmation form shown for GET confirm links.';
$_lang['sendex_prop_tplActivate'] = 'Chunk of email with link to activation of subscription.';
$_lang['sendex_prop_confirmEmail'] = 'Guest subscribe: require email confirmation. Empty value uses the sendex_confirm_email system setting.';
$_lang['sendex_prop_confirmRateLimit'] = 'Seconds between confirmation emails per address and newsletter. Empty value uses the sendex_confirm_rate_limit system setting.';
$_lang['sendex_prop_csrfProtect'] = 'Enable CSRF protection for subscribe/unsubscribe forms. Empty value uses the sendex_csrf_protect system setting.';
$_lang['sendex_prop_sendex_unsubscribe_require_confirm'] = 'Per-widget override of the sendex_unsubscribe_require_confirm system setting: require an explicit confirmation form for GET unsubscribe links. Empty value uses the system setting.';
$_lang['sendex_prop_loadJs'] = 'Register the frontend sendex.js for AJAX forms.';
$_lang['sendex_prop_widgetKey'] = 'Optional key for pages with several Sendex widgets; must match the sendex_widget_key form field.';
$_lang['sendex_prop_linkTTL'] = 'Lifetime of subscription confirmation links, in seconds.';

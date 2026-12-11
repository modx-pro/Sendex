<?php

$_lang['sendex_prop_id'] = 'Идентификатор рассылки.';
$_lang['sendex_prop_showInactive'] = 'Показывать неактивные рассылки?';
$_lang['sendex_prop_msgClass'] = 'CSS-класс сообщения виджета.';

$_lang['sendex_prop_tplSubscribeAuth'] = 'Форма подписки на рассылку для авторизованных пользователей.';
$_lang['sendex_prop_tplSubscribeGuest'] = 'Форма подписки на рассылку для анонимов.';
$_lang['sendex_prop_tplUnsubscribe'] = 'Форма отписки от рассылки.';
$_lang['sendex_prop_tplConfirm'] = 'Форма подтверждения подписки, показываемая по GET-ссылке подтверждения.';
$_lang['sendex_prop_tplActivate'] = 'Чанк с оформлением письма активации подписки.';
$_lang['sendex_prop_confirmEmail'] = 'Подписка гостя: требовать подтверждение по email. Пустое значение берёт системную настройку sendex_confirm_email.';
$_lang['sendex_prop_confirmRateLimit'] = 'Секунды между confirm-письмами на адрес и рассылку. Пустое значение берёт системную настройку sendex_confirm_rate_limit.';
$_lang['sendex_prop_csrfProtect'] = 'Включить CSRF-защиту форм подписки/отписки. Пустое значение берёт системную настройку sendex_csrf_protect.';
$_lang['sendex_prop_sendex_unsubscribe_require_confirm'] = 'Перекрытие системной настройки sendex_unsubscribe_require_confirm для этого виджета: требовать явную форму подтверждения для GET-ссылок отписки. Пустое значение берёт системную настройку.';
$_lang['sendex_prop_loadJs'] = 'Подключать фронтенд-скрипт sendex.js для AJAX-форм.';
$_lang['sendex_prop_widgetKey'] = 'Необязательный ключ для страниц с несколькими виджетами Sendex; должен совпадать с полем формы sendex_widget_key.';
$_lang['sendex_prop_linkTTL'] = 'Время жизни ссылок подтверждения подписки, в секундах.';

<?php

$_lang['area_sendex_main'] = 'Основные';

$_lang['setting_sendex_export_fields'] = 'Поля для экспорта';
$_lang['setting_sendex_export_fields_desc'] = 'Введите данные через запятую. Доступные значения:'
    . ' id,user_id,email,username,fullname,phone,mobilephone';
$_lang['setting_sendex_hide_export_button'] = 'Скрыть кнопку экспорта';
$_lang['setting_sendex_hide_export_button_desc'] = 'Отключает кнопку экспорта списка email адресов в рассылке';
$_lang['setting_sendex_confirm_email'] = 'Требовать подтверждение email гостя';
$_lang['setting_sendex_confirm_email_desc'] = 'Если включено, гость подтверждает подписку по ссылке из письма. '
    . 'Если выключено, email сразу попадает в подписчики (выше риск мусорных адресов).';
$_lang['setting_sendex_confirm_rate_limit'] = 'Лимит confirm-писем (секунды)';
$_lang['setting_sendex_confirm_rate_limit_desc'] = 'Не более одного confirm-письма на адрес и рассылку за окно, '
    . 'плюс лимит по IP. 0 отключает ограничение.';
$_lang['setting_sendex_confirm_rate_limit_adopted'] = 'Флаг применения дефолта лимита confirm-писем (внутренняя)';
$_lang['setting_sendex_confirm_rate_limit_adopted_desc'] = 'Внутренний маркер, выставляемый резолвером настроек после применения дефолта 60 секунд; '
    . 'не даёт повторно включить намеренно отключённый лимит (0) на следующих апгрейдах. Не редактируйте вручную.';
$_lang['setting_sendex_csrf_protect'] = 'Включить CSRF-защиту на фронтенде';
$_lang['setting_sendex_csrf_protect_desc'] = 'Добавляет CSRF-токен в формы подписки/отписки и проверяет его в snippet/AJAX. '
    . 'Включена по умолчанию; кастомные чанки форм должны содержать скрытое поле sendex_csrf.';
$_lang['setting_sendex_unsubscribe_require_confirm'] = 'Подтверждать отписку по ссылке из письма';
$_lang['setting_sendex_unsubscribe_require_confirm_desc'] = 'Если включено, переход по ссылке отписки из письма только показывает форму подтверждения, '
    . 'а подписчик удаляется после её отправки. Защищает от почтовых сканеров ссылок, которые открывают ссылки заранее. '
    . 'На one-click отписку (RFC 8058), которую присылают почтовые клиенты, не влияет.';
$_lang['setting_sendex_queue_max_attempts'] = 'Максимум попыток отправки письма из очереди';
$_lang['setting_sendex_queue_max_attempts_desc'] = 'Сколько раз cron может повторить отправку одного письма после ошибки. 0 отключает лимит (не рекомендуется). После исчерпания попыток письмо удаляется из очереди с записью в лог.';
$_lang['setting_sendex_queue_limit'] = 'Размер пакета очереди';
$_lang['setting_sendex_queue_limit_desc'] = 'Сколько писем из очереди обрабатывает cron или один пакет отправки из менеджера. По умолчанию 100.';
$_lang['setting_sendex_unsubscribe_page'] = 'Страница отписки';
$_lang['setting_sendex_unsubscribe_page_desc'] = 'ID ресурса, который обрабатывает ссылки отписки. 0 — использовать стартовую страницу сайта.';

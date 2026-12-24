<?php
/**
 * Русский лексикон mxApi.
 *
 * @package mxapi
 * @subpackage lexicon
 */

$_lang['mxapi'] = 'mxApi';
$_lang['mxapi_menu_desc'] = 'Каталог эндпоинтов API и клиенты интеграций.';

$_lang['mxapi_endpoints'] = 'Эндпоинты';
$_lang['mxapi_clients'] = 'Клиенты';
$_lang['mxapi_tokens'] = 'Токены';
$_lang['mxapi_log'] = 'Журнал';

$_lang['mxapi_err_no_permission'] = 'Недостаточно прав для этого действия.';
$_lang['mxapi_err_not_found'] = 'Объект не найден.';
$_lang['mxapi_err_no_vendor'] = 'Зависимости mxApi не установлены: нет vendor/autoload.php в core/components/mxapi/.';

/* Системные настройки. Ключи вида setting_<key> / setting_<key>_desc читает грид
   настроек MODX (processors/system/settings/getlist.class.php:104-131); без них в
   списке видно только сырой ключ. Области подписываются ключами area_<area>:
   'mxapi:default' оставлен для установок, созданных до раскладки по областям. */
$_lang['area_mxapi'] = 'mxApi';
$_lang['area_mxapi:default'] = 'mxApi';
$_lang['area_mxapi_access'] = 'mxApi: доступ и контексты';
$_lang['area_mxapi_limits'] = 'mxApi: лимиты и пагинация';
$_lang['area_mxapi_log'] = 'mxApi: журнал и отладка';

$_lang['setting_mxapi.enabled'] = 'API включён';
$_lang['setting_mxapi.enabled_desc'] = 'Рубильник: при «Нет» точка входа отвечает 503 на любой запрос, включая каталог эндпоинтов.';
$_lang['setting_mxapi.route_prefix'] = 'Префикс маршрутов';
$_lang['setting_mxapi.route_prefix_desc'] = 'Публичный префикс публичных маршрутов, по умолчанию /mxapi/v1. Проектные алиасы задаются в core/config/mxapi.php.';
$_lang['setting_mxapi.context'] = 'Контекст по умолчанию';
$_lang['setting_mxapi.context_desc'] = 'Контекст MODX, в котором проверяются права и выполняются процессоры, если эндпоинт не объявил свой. Управляющие эндпоинты работают в mgr.';
$_lang['setting_mxapi.allow_request_context'] = 'Разрешить выбор контекста запросом';
$_lang['setting_mxapi.allow_request_context_desc'] = 'Позволяет вызывающей системе указать контекст заголовком X-MxApi-Context — только для эндпоинтов, объявивших контекст «из запроса». Нужно на мультисайте; по умолчанию выключено, так как расширяет поверхность атаки. Контекст всё равно обязан быть разрешён клиенту (поле contexts).';
$_lang['setting_mxapi.token_ttl'] = 'Время жизни токена, сек.';
$_lang['setting_mxapi.token_ttl_desc'] = 'Сколько живёт выданный bearer-токен. Отзыв работает мгновенно независимо от этого значения.';
$_lang['setting_mxapi.default_limit'] = 'Размер страницы по умолчанию';
$_lang['setting_mxapi.default_limit_desc'] = 'Применяется, когда клиент не передал limit.';
$_lang['setting_mxapi.max_limit'] = 'Максимальный размер страницы';
$_lang['setting_mxapi.max_limit_desc'] = 'Жёсткий потолок: значения выше приводятся к нему, чтобы один запрос не выгружал всю таблицу.';
$_lang['setting_mxapi.rate_limit_per_minute'] = 'Лимит запросов в минуту';
$_lang['setting_mxapi.rate_limit_per_minute_desc'] = 'Ограничение на клиента; 0 — выключено. У клиента может быть свой лимит в поле rate_limit — он важнее.';
$_lang['setting_mxapi.cursor_secret'] = 'Ключ подписи курсоров';
$_lang['setting_mxapi.cursor_secret_desc'] = 'Генерируется при установке. Курсор постраничного обхода подписывается этим ключом, поэтому чужой или подправленный курсор отбрасывается. Пустое значение выключает курсорную пагинацию; смена ключа обесценивает выданные курсоры — обходы начнутся заново.';
$_lang['setting_mxapi.trusted_proxies'] = 'Доверенные прокси';
$_lang['setting_mxapi.trusted_proxies_desc'] = 'IP или подсети (CIDR) через запятую. Только для них учитывается X-Forwarded-For при определении адреса клиента. Если сайт стоит за балансировщиком или CDN, укажите его адреса: иначе все клиенты получат один адрес и общий счётчик отказов.';
$_lang['setting_mxapi.log_reads'] = 'Писать в журнал успешные чтения';
$_lang['setting_mxapi.log_reads_desc'] = 'Записи и ошибки пишутся всегда. Успешные чтения — только при «Да»: иначе журнал превращается в счётчик обращений.';
$_lang['setting_mxapi.log_lifetime'] = 'Срок хранения журнала, сек.';
$_lang['setting_mxapi.log_lifetime_desc'] = 'Старые записи удаляются автоматически, не чаще раза в час. 0 — не чистить.';
$_lang['setting_mxapi.cors_origins'] = 'Разрешённые Origin (CORS)';
$_lang['setting_mxapi.cors_origins_desc'] = 'Через запятую; «*» разрешает любой. Пусто — заголовки CORS не отдаются.';
$_lang['setting_mxapi.debug'] = 'Отдавать детали внутренних ошибок';
$_lang['setting_mxapi.debug_desc'] = 'Только для отладки: в ответе появляется текст исключения. На боевом сайте держать выключенным.';

$_lang['setting_mxapi.catalog_filter'] = 'Что показывать в каталоге';
$_lang['setting_mxapi.catalog_filter_desc'] = 'scope — только эндпоинты, которые можно вызвать предъявленным токеном; permission — только те, на которые у пользователя есть право MODX; all — весь публичный контракт сайта.';

/* Вкладка «mxApi» на странице правки пользователя: клиенты интеграции.
   Клиент — это пара client_id/client_secret, по которой внешняя система
   получает токен и работает от имени этого пользователя. */
$_lang['mxapi_client_intro'] = 'Клиенты интеграции работают от имени этого пользователя и ограничены его правами. Секрет показывается один раз — при создании и при перевыпуске.';
$_lang['mxapi_client_create'] = 'Добавить';
$_lang['mxapi_client_edit'] = 'Изменить';
$_lang['mxapi_client_remove'] = 'Удалить';
$_lang['mxapi_client_regenerate'] = 'Перевыпустить секрет';
$_lang['mxapi_client_activate'] = 'Включить';
$_lang['mxapi_client_deactivate'] = 'Отключить';

$_lang['mxapi_client_name'] = 'Название';
$_lang['mxapi_client_key'] = 'client_id';
$_lang['mxapi_client_scopes'] = 'Доступ';
$_lang['mxapi_client_tokens'] = 'Живых токенов';
$_lang['mxapi_client_createdon'] = 'Создан';

$_lang['mxapi_client_ttl'] = 'Время жизни токена';
$_lang['mxapi_client_ttl_site'] = 'Как на сайте';
$_lang['mxapi_client_ttl_custom'] = 'Своё значение';
$_lang['mxapi_client_ttl_never'] = 'Бессрочно';
$_lang['mxapi_client_ttl_seconds'] = 'Секунд';
$_lang['mxapi_client_ttl_sec_short'] = 'сек.';
$_lang['mxapi_client_ttl_never_warning'] = 'Бессрочный токен не истекает сам: отозвать его можно только вручную — отключением клиента или перевыпуском секрета с отзывом токенов. Включайте для интеграций, которые нельзя научить перевыпуску.';

$_lang['mxapi_client_window_create'] = 'Новый клиент интеграции';
$_lang['mxapi_client_window_update'] = 'Клиент интеграции';
$_lang['mxapi_client_scopes_caption'] = 'Что разрешено клиенту. Показаны только те scope, на которые у пользователя есть права MODX.';
$_lang['mxapi_client_scopes_all'] = 'Все эндпоинты';
$_lang['mxapi_client_scopes_none_allowed'] = 'Пользователю не выдан доступ к namespace mxapi — выдавать нечего.';
$_lang['mxapi_client_scopes_none_exist'] = 'На сайте нет ни одного эндпоинта со scope.';

$_lang['mxapi_client_secret_title'] = 'Учётные данные клиента';
$_lang['mxapi_client_secret_warning'] = 'Секрет показывается один раз. Скопируйте его сейчас: в базе хранится только хэш, и восстановить значение невозможно — останется лишь перевыпустить.';
$_lang['mxapi_client_secret_copy'] = 'Скопировать секрет';
$_lang['mxapi_client_secret_copied'] = 'Секрет скопирован';
$_lang['mxapi_client_remove_confirm'] = 'Удалить клиента вместе с его токенами? Интеграция, которая ими пользуется, перестанет работать сразу.';
$_lang['mxapi_client_regenerate_confirm'] = 'Будет выпущен новый секрет, старый перестанет работать. Выданные клиенту токены отзываются вместе с ним: снимите отметку, если это плановая замена и интеграция должна доработать на текущем токене.';
$_lang['mxapi_client_revoke_tokens'] = 'Отозвать выданные токены';

$_lang['mxapi_client_err_user_ns'] = 'Не указан пользователь.';
$_lang['mxapi_client_err_user_nf'] = 'Пользователь не найден.';
$_lang['mxapi_client_err_nf'] = 'Клиент не найден.';
$_lang['mxapi_client_err_name_ns'] = 'Укажите название клиента.';
$_lang['mxapi_client_err_scopes_ns'] = 'Выберите хотя бы один scope.';
$_lang['mxapi_client_err_scope_na'] = 'Scope недоступен этому пользователю: [[+scope]]';
$_lang['mxapi_client_err_ttl'] = 'Время жизни токена: 0 — как на сайте, -1 — бессрочно, иначе не меньше 60 секунд.';
$_lang['mxapi_client_err_save'] = 'Не удалось сохранить клиента.';
$_lang['mxapi_client_err_remove'] = 'Не удалось удалить клиента.';

$_lang['mxapi_client_actions'] = 'Действия';
$_lang['mxapi_client_regenerate_short'] = 'Перевыпустить';

$_lang['setting_mxapi.password_grant'] = 'Вход по логину и паролю';
$_lang['setting_mxapi.password_grant_desc'] = 'Разрешить выдачу токена по логину и паролю пользователя MODX. Для интеграций рекомендуется ключ клиента: его выпускают на вкладке «mxApi» у пользователя.';
$_lang['setting_mxapi.password_grant_sudo'] = 'Вход по паролю для sudo';
$_lang['setting_mxapi.password_grant_sudo_desc'] = 'Разрешить вход по паролю пользователям с признаком sudo. Работает только вместе с mxapi.password_grant.';
$_lang['setting_mxapi.allow_route_param'] = 'Маршрут параметром route';
$_lang['setting_mxapi.allow_route_param_desc'] = 'Принимать адрес вида index.php?route=/mxapi/v1/... Нужен там, где не настроен rewrite. Если выключить, работает только адрес с префиксом.';
$_lang['setting_mxapi.failure_limit_per_minute'] = 'Отказов в минуту с адреса';
$_lang['setting_mxapi.failure_limit_per_minute_desc'] = 'После этого числа ответов с ошибкой доступа адрес получает 429 до конца минуты. 0 — выключено.';

$_lang['mxapi_client_contexts'] = 'Контексты';
$_lang['mxapi_client_contexts_empty'] = 'Пусто — контекст по умолчанию, * — любой';
$_lang['mxapi_client_allowed_ips'] = 'Разрешённые IP';
$_lang['mxapi_client_allowed_ips_empty'] = 'Через запятую, можно подсети; пусто — любые';
$_lang['mxapi_client_rate_limit'] = 'Запросов в минуту';
$_lang['mxapi_client_rate_limit_empty'] = '0 — как на сайте';
$_lang['mxapi_client_err_ip'] = 'Неверный IP-адрес или подсеть: [[+ip]]';
$_lang['mxapi_client_err_context'] = 'Контекст не найден: [[+context]]';
$_lang['mxapi_client_err_rate'] = 'Лимит запросов — целое число от 0.';
$_lang['mxapi_token_title'] = 'Действующие токены';
$_lang['mxapi_token_password'] = 'Вход по паролю';
$_lang['mxapi_token_source'] = 'Кому выдан';
$_lang['mxapi_token_ip'] = 'IP';
$_lang['mxapi_token_last_used'] = 'Последний запрос';
$_lang['mxapi_token_expires'] = 'Действует до';
$_lang['mxapi_token_revoke'] = 'Отозвать';
$_lang['mxapi_token_revoke_all'] = 'Отозвать все';
$_lang['mxapi_token_revoke_confirm'] = 'Отозвать токен? Следующий запрос с ним получит отказ.';
$_lang['mxapi_token_revoke_all_confirm'] = 'Отозвать все токены этого пользователя, включая токены его клиентов?';
$_lang['mxapi_token_err_nf'] = 'Действующий токен не найден.';

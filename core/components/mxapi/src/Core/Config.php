<?php

namespace MxApi\Core;

/**
 * Конфигурация mxApi.
 *
 * Собирается из трёх источников, приоритет по возрастанию:
 *   1) значения по умолчанию (здесь);
 *   2) системные настройки MODX (mxapi.*) — их читает платформенный адаптер;
 *   3) core/config/mxapi.php конкретного сайта.
 *
 * Проектный файл — единственное место, где допустимы алиасы legacy-маршрутов
 * и регистрация эндпоинтов конкретного сайта: пакетные умолчания их не знают.
 *
 * @api Вызывается провайдерами; наследование не поддерживается.
 */
class Config
{
    /** @var array */
    private $values;

    /** @var array */
    private static $defaults = [
        'enabled' => true,
        'route_prefix' => '/mxapi/v1',
        // Контекст MODX по умолчанию: в нём проверяются права и выполняются
        // процессоры, если эндпоинт не объявил свой.
        'context' => 'mgr',
        // Разрешить вызывающей системе выбирать контекст заголовком
        // X-MxApi-Context. Выключено: контекст из запроса расширяет поверхность
        // атаки, включаться должно осознанно.
        'allow_request_context' => false,
        'token_ttl' => 86400,
        'default_limit' => 100,
        'max_limit' => 1000,
        'rate_limit_per_minute' => 120,
        // Отказов с одного адреса в минуту (неверный токен, нет такого маршрута); 0 — без лимита.
        'failure_limit_per_minute' => 60,
        // Вход по логину и паролю; отдельный допуск — для sudo-пользователей.
        'password_grant' => false,
        'password_grant_sudo' => false,
        // Принимать маршрут параметром ?route= (нужен клиентам без ЧПУ).
        'allow_route_param' => true,
        // Ключ подписи курсоров постраничного обхода. Генерируется при установке
        // пакета; пустое значение выключает курсорную пагинацию, а не разрешает
        // её без подписи.
        'cursor_secret' => '',
        'trusted_proxies' => [],
        'providers' => [],
        'middleware' => [],
        'endpoints' => [],
        'route_aliases' => [],
        // Что показывать в каталоге и OpenAPI: all | scope | permission.
        'catalog_filter' => 'scope',
        'log_reads' => false,
        'log_lifetime' => 2592000,
        'cors_origins' => [],
        'debug' => false,
    ];

    public function __construct(array $values = [])
    {
        $this->values = array_merge(self::$defaults, $values);
    }

    /**
     * @param string $key
     * @param mixed $default
     * @return mixed
     */
    public function get($key, $default = null)
    {
        return array_key_exists($key, $this->values) ? $this->values[$key] : $default;
    }

    /**
     * @param string $key
     * @return int
     */
    public function getInt($key)
    {
        return (int)$this->get($key, 0);
    }

    /**
     * @param string $key
     * @return bool
     */
    public function getBool($key)
    {
        $value = $this->get($key, false);
        if (is_string($value)) {
            return $value !== '' && $value !== '0' && strtolower($value) !== 'false';
        }

        return (bool)$value;
    }

    /**
     * Список: принимает массив либо строку через запятую/пробел.
     *
     * @param string $key
     * @return array
     */
    public function getList($key)
    {
        $value = $this->get($key, []);
        if (is_array($value)) {
            return array_values(array_filter(array_map('trim', $value), [$this, 'notEmpty']));
        }

        $items = preg_split('/[\s,]+/', trim((string)$value));
        if (!is_array($items)) {
            return [];
        }

        return array_values(array_filter(array_map('trim', $items), [$this, 'notEmpty']));
    }

    /**
     * @return array
     */
    public function toArray()
    {
        return $this->values;
    }

    /**
     * @param string $item
     * @return bool
     */
    private function notEmpty($item)
    {
        return $item !== '';
    }
}

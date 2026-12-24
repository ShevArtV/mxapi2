<?php

namespace MxApi\Core\Security;

use MxApi\Core\Http\ApiException;

/**
 * Хранилище на двух таблицах MySQL.
 *
 * Работает через prepare() соединения MODX, без моделей xPDO: атомарность
 * держится на INSERT … ON DUPLICATE KEY UPDATE, которого в моделях нет.
 *
 * @internal
 */
class SqlGuardStore implements GuardStoreInterface
{
    /** @var object Соединение с методом prepare(). */
    private $connection;

    /** @var string */
    private $prefix;

    /** @var callable function(string $message): void */
    private $logger;

    /** @var bool */
    private $created = false;

    /**
     * @param object $connection
     * @param string $prefix Префикс таблиц сайта.
     * @param callable $logger
     */
    public function __construct($connection, $prefix, callable $logger)
    {
        $this->connection = $connection;
        $this->prefix = (string)$prefix;
        $this->logger = $logger;
    }

    /**
     * @param string $prefix
     * @return string[] Запросы создания таблиц (общие для резолвера и ленивого создания).
     */
    public static function createTableSql($prefix)
    {
        $tail = ' ENGINE=InnoDB DEFAULT CHARSET=utf8mb4';

        return [
            'CREATE TABLE IF NOT EXISTS `' . $prefix . 'mxapi_rate` ('
            . '`key_hash` char(64) CHARACTER SET ascii NOT NULL, `hits` int unsigned NOT NULL DEFAULT 0, '
            . '`expires_at` bigint unsigned NOT NULL DEFAULT 0, '
            . 'PRIMARY KEY (`key_hash`), KEY `expires_at` (`expires_at`))' . $tail,
            'CREATE TABLE IF NOT EXISTS `' . $prefix . 'mxapi_idempotency` ('
            . '`key_hash` char(64) CHARACTER SET ascii NOT NULL, `fingerprint` varchar(64) CHARACTER SET ascii NOT NULL DEFAULT \'\', '
            . '`status` smallint unsigned NOT NULL DEFAULT 0, `response` mediumtext NULL, '
            . '`createdon` bigint unsigned NOT NULL DEFAULT 0, `expires_at` bigint unsigned NOT NULL DEFAULT 0, '
            . 'PRIMARY KEY (`key_hash`), KEY `expires_at` (`expires_at`))' . $tail,
        ];
    }

    /**
     * @param string $key
     * @return string
     */
    public static function hashKey($key)
    {
        return hash('sha256', (string)$key);
    }

    public function hit($key, $window, $now)
    {
        $hash = self::hashKey($key);
        // hits считается первым: MySQL присваивает слева направо, и второе
        // выражение обязано видеть ещё старый expires_at. Своё значение берётся
        // через LAST_INSERT_ID(): в строке уже может быть чужой прирост.
        $this->execute(
            'INSERT INTO `{p}mxapi_rate` (`key_hash`, `hits`, `expires_at`) VALUES (?, LAST_INSERT_ID(1), ?) '
            . 'ON DUPLICATE KEY UPDATE `hits` = LAST_INSERT_ID(IF(`expires_at` <= ?, 1, `hits` + 1)), '
            . '`expires_at` = IF(`expires_at` <= ?, ?, `expires_at`)',
            [$hash, $now + $window, $now, $now, $now + $window]
        );
        $row = $this->execute('SELECT LAST_INSERT_ID() AS `hits`, `expires_at` FROM `{p}mxapi_rate` WHERE `key_hash` = ?', [$hash])
            ->fetch(\PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            throw ApiException::serviceUnavailable();
        }

        return ['hits' => (int)$row['hits'], 'expires' => (int)$row['expires_at']];
    }

    public function refund($key)
    {
        $this->execute(
            'UPDATE `{p}mxapi_rate` SET `hits` = `hits` - 1 WHERE `key_hash` = ? AND `hits` > 0',
            [self::hashKey($key)]
        );
    }

    public function forget($key)
    {
        $this->execute('DELETE FROM `{p}mxapi_rate` WHERE `key_hash` = ?', [self::hashKey($key)]);
    }

    public function reserve($key, $fingerprint, $ttl, $now)
    {
        $hash = self::hashKey($key);
        $this->execute('DELETE FROM `{p}mxapi_idempotency` WHERE `key_hash` = ? AND `expires_at` <= ?', [$hash, $now]);

        $inserted = $this->execute(
            'INSERT IGNORE INTO `{p}mxapi_idempotency` (`key_hash`, `fingerprint`, `status`, `createdon`, `expires_at`) '
            . 'VALUES (?, ?, 0, ?, ?)',
            [$hash, $fingerprint, $now, $now + $ttl]
        )->rowCount();
        if ($inserted > 0) {
            return null;
        }

        $row = $this->execute(
            'SELECT `fingerprint`, `status`, `response`, `expires_at` FROM `{p}mxapi_idempotency` WHERE `key_hash` = ?',
            [$hash]
        )->fetch(\PDO::FETCH_ASSOC);

        // Строки нет — соседний запрос только что снял бронь: клиент повторит.
        return [
            'fingerprint' => is_array($row) ? (string)$row['fingerprint'] : $fingerprint,
            'status' => is_array($row) ? (int)$row['status'] : 0,
            'response' => is_array($row) ? $row['response'] : null,
            'expires' => is_array($row) ? (int)$row['expires_at'] : $now + 1,
        ];
    }

    public function complete($key, $status, $response, $expires)
    {
        $this->execute(
            'UPDATE `{p}mxapi_idempotency` SET `status` = ?, `response` = ?, `expires_at` = ? WHERE `key_hash` = ?',
            [(int)$status, $response, (int)$expires, self::hashKey($key)]
        );
    }

    public function release($key)
    {
        $this->execute('DELETE FROM `{p}mxapi_idempotency` WHERE `key_hash` = ?', [self::hashKey($key)]);
    }

    public function purge($now)
    {
        return $this->execute('DELETE FROM `{p}mxapi_rate` WHERE `expires_at` <= ?', [$now])->rowCount()
            + $this->execute('DELETE FROM `{p}mxapi_idempotency` WHERE `expires_at` <= ?', [$now])->rowCount();
    }

    /**
     * @param string $sql {p} — префикс таблиц.
     * @param array $params
     * @return \PDOStatement
     * @throws ApiException Хранилище недоступно.
     */
    private function execute($sql, array $params)
    {
        $sql = str_replace('{p}', $this->prefix, $sql);
        $error = '';
        $statement = $this->attempt($sql, $params, $error);
        if (!$statement && !$this->created) {
            // Таблиц может не быть, если файлы обновили без установщика.
            $this->created = true;
            $ignored = '';
            foreach (self::createTableSql($this->prefix) as $create) {
                $this->attempt($create, [], $ignored);
            }
            $statement = $this->attempt($sql, $params, $error);
        }
        if (!$statement) {
            call_user_func($this->logger, 'Хранилище ограничений недоступно: ' . $error);
            throw ApiException::serviceUnavailable();
        }

        return $statement;
    }

    /**
     * @param string $sql
     * @param array $params
     * @param string $error
     * @return \PDOStatement|null
     */
    private function attempt($sql, array $params, &$error)
    {
        try {
            $statement = $this->connection->prepare($sql);
            if ($statement && $statement->execute($params)) {
                return $statement;
            }
            $info = $statement ? $statement->errorInfo() : [];
            $error = isset($info[2]) ? (string)$info[2] : 'запрос не подготовлен';
        } catch (\Throwable $exception) {
            $error = $exception->getMessage();
        }

        return null;
    }
}

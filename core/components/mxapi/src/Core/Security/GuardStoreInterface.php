<?php

namespace MxApi\Core\Security;

/**
 * Общее хранилище счётчиков и броней идемпотентности.
 *
 * Все изменения атомарны: одновременные запросы видят один счётчик и одну
 * бронь. Недоступное хранилище — исключение service_unavailable, а не
 * молчаливый пропуск проверки.
 *
 * @internal Реализуется платформой, пакетам не нужно.
 */
interface GuardStoreInterface
{
    /**
     * Увеличивает счётчик и возвращает его состояние.
     *
     * @param string $key
     * @param int $window Длина окна в секундах.
     * @param int $now
     * @return array ['hits' => int, 'expires' => int]
     */
    public function hit($key, $window, $now);

    /**
     * Возвращает одно обращение: попытка оказалась законной.
     *
     * @param string $key
     * @return void
     */
    public function refund($key);

    /**
     * @param string $key
     * @return void
     */
    public function forget($key);

    /**
     * Бронирует ключ идемпотентности.
     *
     * @param string $key
     * @param string $fingerprint
     * @param int $ttl Срок брони, пока запрос выполняется.
     * @param int $now
     * @return array|null null — бронь наша; иначе ['fingerprint', 'status', 'response', 'expires'].
     */
    public function reserve($key, $fingerprint, $ttl, $now);

    /**
     * Сохраняет результат забронированного запроса.
     *
     * @param string $key
     * @param int $status
     * @param string|null $response JSON тела; null — ответ не сохранён.
     * @param int $expires
     * @return void
     */
    public function complete($key, $status, $response, $expires);

    /**
     * @param string $key
     * @return void
     */
    public function release($key);

    /**
     * @param int $now
     * @return int Сколько записей удалено.
     */
    public function purge($now);
}

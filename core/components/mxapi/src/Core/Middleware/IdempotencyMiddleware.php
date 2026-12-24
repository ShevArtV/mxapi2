<?php

namespace MxApi\Core\Middleware;

use MxApi\Core\Endpoint\EndpointContext;
use MxApi\Core\Http\ApiException;
use MxApi\Core\Http\Request;
use MxApi\Core\Http\Response;

/**
 * Повтор изменяющего запроса по ключу идемпотентности.
 *
 * Клиент, у которого оборвалась сеть, не знает, создался заказ или нет. Без
 * этого механизма единственный безопасный вариант — не повторять запрос вовсе,
 * то есть потерять данные. С заголовком Idempotency-Key повтор возвращает
 * ответ первого успешного вызова, а не выполняет операцию второй раз.
 *
 * Ключ принадлежит тому, кто его прислал, и привязан к эндпоинту, контексту и
 * содержимому запроса. До выполнения ключ бронируется, поэтому одновременный
 * повтор операцию второй раз не запустит.
 *
 * Применяется только к изменяющим эндпоинтам: у чтения повтор безопасен и так.
 * Вход и отзыв токена идемпотентность не поддерживают.
 *
 * @internal Встроенный обработчик ядра.
 */
class IdempotencyMiddleware implements MiddlewareInterface
{
    const HEADER = 'idempotency-key';
    const MAX_KEY_LENGTH = 100;
    const MAX_RESPONSE_BYTES = 262144;
    const RESERVE_SECONDS = 900;
    const DEFAULT_LIFETIME = 2592000;

    /**
     * {@inheritdoc}
     */
    public function process(Request $request, EndpointContext $context, callable $next)
    {
        $metadata = $context->getMetadata();
        $key = trim($request->getHeader(self::HEADER));

        if ($key === '' || !$metadata || !$metadata->isWrite() || $metadata->isSensitive()) {
            return $next($request);
        }
        if (strlen($key) > self::MAX_KEY_LENGTH) {
            throw ApiException::idempotencyKeyInvalid(self::MAX_KEY_LENGTH);
        }

        $platform = $context->getPlatform();
        $store = $platform->getGuardStore();
        $auth = $context->getAuth();
        $storageKey = self::storageKey(
            $auth ? $auth->getClientId() : 0,
            $auth ? $auth->getUser()->getId() : 0,
            $auth ? '' : $request->getIp(),
            $metadata->getId(),
            $platform->getContextKey(),
            $key
        );
        $fingerprint = $this->fingerprint($request);

        $previous = $store->reserve($storageKey, $fingerprint, self::RESERVE_SECONDS, $platform->now());
        if ($previous !== null) {
            return $this->replay($previous, $fingerprint, $platform->now());
        }

        try {
            $response = $next($request);
        } catch (\Throwable $exception) {
            $store->release($storageKey);
            throw $exception;
        }

        if ($response->getStatus() >= 400) {
            $store->release($storageKey);

            return $response;
        }

        $lifetime = $context->getConfig()->getInt('log_lifetime');
        try {
            $store->complete(
                $storageKey,
                $response->getStatus(),
                $this->encode($response),
                $platform->now() + ($lifetime > 0 ? $lifetime : self::DEFAULT_LIFETIME)
            );
        } catch (\Throwable $exception) {
            // Операция выполнена: ошибкой ответить нельзя, клиент её повторит.
            $platform->log('error', 'Результат запроса с ключом идемпотентности не сохранён.');
        }

        return $response;
    }

    /**
     * @param int $clientId
     * @param int $userId
     * @param string $ip Только для запросов без токена.
     * @param string $endpointId
     * @param string $contextKey
     * @param string $key
     * @return string
     */
    public static function storageKey($clientId, $userId, $ip, $endpointId, $contextKey, $key)
    {
        return json_encode([(int)$clientId, (int)$userId, (string)$ip, (string)$endpointId, (string)$contextKey, bin2hex($key)]);
    }

    /**
     * @param array $previous
     * @param string $fingerprint
     * @param int $now
     * @return Response
     * @throws ApiException
     */
    private function replay(array $previous, $fingerprint, $now)
    {
        // Пустой отпечаток — запись, перенесённая из прежних версий пакета.
        if ($previous['fingerprint'] !== '' && !hash_equals($previous['fingerprint'], $fingerprint)) {
            throw ApiException::idempotencyKeyReused();
        }
        if ((int)$previous['status'] === 0) {
            throw ApiException::idempotencyInProgress(max(1, min(60, (int)$previous['expires'] - $now)));
        }

        $payload = json_decode((string)$previous['response'], true);
        if (!is_array($payload)) {
            throw ApiException::idempotencyResultUnavailable();
        }

        // Повтор отдаёт сохранённый ответ и честно об этом сообщает:
        // клиент должен понимать, что операция не выполнялась заново.
        return Response::success(
            isset($payload['data']) ? $payload['data'] : null,
            isset($payload['meta']) ? $payload['meta'] : [],
            (int)$previous['status']
        )->withHeader('Idempotency-Replayed', 'true');
    }

    /**
     * @param Request $request
     * @return string
     */
    private function fingerprint(Request $request)
    {
        $params = $request->getParams();
        $this->sortKeys($params);

        return hash('sha256', serialize([$request->getMethod(), $request->getPath(), $params]));
    }

    /**
     * @param array $params
     * @return void
     */
    private function sortKeys(array &$params)
    {
        ksort($params, SORT_STRING);
        foreach ($params as &$value) {
            if (is_array($value)) {
                $this->sortKeys($value);
            }
        }
    }

    /**
     * @param Response $response
     * @return string|null null — ответ сохранить нельзя (поток или слишком велик).
     */
    private function encode(Response $response)
    {
        if ($response->isStream() || !is_array($response->getPayload())) {
            return null;
        }

        $encoded = json_encode($response->getPayload(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return $encoded === false || strlen($encoded) > self::MAX_RESPONSE_BYTES ? null : $encoded;
    }
}

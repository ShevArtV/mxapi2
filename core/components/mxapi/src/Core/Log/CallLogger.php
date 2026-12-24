<?php

namespace MxApi\Core\Log;

use MxApi\Core\Auth\AuthContext;
use MxApi\Core\Config;
use MxApi\Core\Endpoint\EndpointMetadata;
use MxApi\Core\Http\Request;
use MxApi\Core\Platform\PlatformInterface;
use MxApi\Core\Security\SecretMask;

/**
 * Запись вызова в журнал. Тела ответов в журнал не попадают.
 *
 * @internal
 */
class CallLogger
{
    /** @var string[] Поля входа, которые можно хранить. */
    private static $sensitiveFields = ['grant_type', 'scope', 'client_id', 'username'];

    /** @var PlatformInterface */
    private $platform;

    /** @var Config */
    private $config;

    public function __construct(PlatformInterface $platform, Config $config)
    {
        $this->platform = $platform;
        $this->config = $config;
    }

    /**
     * @param Request $request
     * @param EndpointMetadata|null $metadata
     * @param AuthContext|null $auth
     * @param int $status
     * @param string $errorCode
     * @param float $startedAt
     * @param string $contextKey Контекст, в котором эндпоинт был запущен.
     * @return void
     */
    public function write(Request $request, $metadata, $auth, $status, $errorCode, $startedAt, $contextKey)
    {
        // Успешные чтения по умолчанию не пишем: журнал нужен для аудита
        // изменений и разбора отказов, а не для счётчика обращений.
        if (!($metadata && $metadata->isWrite()) && $status < 400 && !$this->config->getBool('log_reads')) {
            return;
        }

        $params = $metadata && $metadata->isSensitive()
            ? SecretMask::only($request->getParams(), self::$sensitiveFields)
            : SecretMask::mask($request->getParams());

        $this->platform->getLogRepository()->write([
            'createdon' => $this->platform->now(),
            'client_id' => $auth ? $auth->getClientId() : 0,
            'user_id' => $auth ? $auth->getUser()->getId() : 0,
            'endpoint' => $metadata ? $metadata->getId() : '',
            // Контекст обязателен в аудите: на мультисайте «кто менял заказ» без
            // указания сайта бессмысленно.
            'context' => (string)$contextKey,
            'route' => $request->getPath(),
            'method' => $request->getMethod(),
            'status' => (int)$status,
            'error_code' => (string)$errorCode,
            'duration_ms' => (int)round((microtime(true) - $startedAt) * 1000),
            'ip' => $request->getIp(),
            'actor' => $auth ? $auth->getActor() : '',
            'idempotency_key' => trim($request->getHeader('idempotency-key')),
            'request_summary' => SecretMask::limit($params),
            'response_summary' => null,
        ]);
    }
}

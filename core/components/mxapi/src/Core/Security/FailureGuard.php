<?php

namespace MxApi\Core\Security;

use MxApi\Core\Auth\AuthContext;
use MxApi\Core\Config;
use MxApi\Core\Endpoint\EndpointMetadata;
use MxApi\Core\Http\ApiException;
use MxApi\Core\Http\Request;
use MxApi\Core\Platform\PlatformInterface;

/**
 * Лимит отказов с одного адреса и прореживание записей о них в журнале.
 *
 * Считает только отказы: запросы с действующим токеном с того же адреса
 * проходят как обычно.
 *
 * @internal
 */
class FailureGuard
{
    const WINDOW_SECONDS = 60;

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
     * @param ApiException $exception
     * @param Request $request
     * @param EndpointMetadata|null $metadata
     * @param AuthContext|null $auth
     * @param bool $entered Дошёл ли запрос до эндпоинта и его обработчиков.
     * @return array [ApiException для ответа, bool писать ли в журнал]
     */
    public function register(ApiException $exception, Request $request, $metadata, $auth, $entered)
    {
        try {
            $store = $this->platform->getGuardStore();
            $now = $this->platform->now();
            $address = ClientAddress::bucket($request->getIp());

            if ($exception->getStatus() === 429) {
                $subject = $auth ? 'user:' . $auth->getClientId() . ':' . $auth->getUser()->getId() : 'ip:' . $address;
                $state = $store->hit('journal:' . $subject, self::WINDOW_SECONDS, $now);

                return [$exception, $state['hits'] === 1];
            }

            $limit = $this->config->getInt('failure_limit_per_minute');
            if ($limit < 1 || ($entered && !($metadata && $metadata->isSensitive()))) {
                return [$exception, true];
            }

            $state = $store->hit('failure:' . $address, self::WINDOW_SECONDS, $now);
            if ($state['hits'] <= $limit) {
                return [$exception, true];
            }
            if ($exception->getStatus() < 500) {
                $exception = ApiException::rateLimited($limit, self::WINDOW_SECONDS, $state['expires'] - $now);
            }

            return [$exception, $state['hits'] === $limit + 1];
        } catch (\Throwable $error) {
            // Запрос и так отклонён; о недоступном хранилище уже записано в лог.
            return [$exception, true];
        }
    }
}

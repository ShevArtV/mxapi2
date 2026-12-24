<?php

namespace MxApi\Core\Middleware;

use MxApi\Core\Endpoint\EndpointContext;
use MxApi\Core\Http\ApiException;
use MxApi\Core\Http\Request;
use MxApi\Core\Security\ClientAddress;

/**
 * Ограничение частоты запросов: окно в одну минуту.
 *
 * Лимит берётся у клиента (поле rate_limit), иначе из настройки
 * mxapi.rate_limit_per_minute. Ключ — клиент, а при его отсутствии IP:
 * иначе один клиент выбирал бы лимит за всех, кто пришёл с того же адреса.
 *
 * Счётчик атомарный и общий для всех процессов PHP: одновременные запросы
 * друг друга не затирают.
 *
 * @internal Встроенный обработчик ядра.
 */
class RateLimitMiddleware implements MiddlewareInterface
{
    const WINDOW_SECONDS = 60;

    /**
     * {@inheritdoc}
     */
    public function process(Request $request, EndpointContext $context, callable $next)
    {
        $limit = $this->resolveLimit($context);
        if ($limit < 1) {
            return $next($request);
        }

        $platform = $context->getPlatform();
        $now = $platform->now();
        $state = $platform->getGuardStore()->hit(
            'request:' . $this->resolveSubject($request, $context),
            self::WINDOW_SECONDS,
            $now
        );

        if ($state['hits'] > $limit) {
            throw ApiException::rateLimited($limit, self::WINDOW_SECONDS, $state['expires'] - $now);
        }

        $response = $next($request);

        return $response
            ->withHeader('X-RateLimit-Limit', (string)$limit)
            ->withHeader('X-RateLimit-Remaining', (string)max(0, $limit - $state['hits']))
            ->withHeader('X-RateLimit-Reset', (string)$state['expires']);
    }

    /**
     * @param EndpointContext $context
     * @return int
     */
    private function resolveLimit(EndpointContext $context)
    {
        $auth = $context->getAuth();
        if ($auth && $auth->getClient() && $auth->getClient()->getRateLimit() > 0) {
            return $auth->getClient()->getRateLimit();
        }

        return $context->getConfig()->getInt('rate_limit_per_minute');
    }

    /**
     * @param Request $request
     * @param EndpointContext $context
     * @return string
     */
    private function resolveSubject(Request $request, EndpointContext $context)
    {
        $auth = $context->getAuth();
        if ($auth && $auth->getClientId() > 0) {
            return 'client:' . $auth->getClientId();
        }
        if ($auth) {
            return 'user:' . $auth->getUser()->getId();
        }

        return 'ip:' . ClientAddress::bucket($request->getIp());
    }
}

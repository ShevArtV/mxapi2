<?php

namespace MxApi\Core\Security;

use MxApi\Core\Http\ApiException;
use MxApi\Core\Platform\PlatformInterface;

/**
 * Ограничение попыток входа по логину и паролю.
 *
 * @internal
 */
class LoginGuard
{
    const WINDOW_SECONDS = 900;
    const PAIR_LIMIT = 10;
    const IP_LIMIT = 30;

    /** @var PlatformInterface */
    private $platform;

    public function __construct(PlatformInterface $platform)
    {
        $this->platform = $platform;
    }

    /**
     * Попытка засчитывается до сверки пароля, иначе параллельные запросы
     * проходят мимо счётчика.
     *
     * @param string $username
     * @param string $ip
     * @return void
     * @throws ApiException
     */
    public function attempt($username, $ip)
    {
        $store = $this->platform->getGuardStore();
        $now = $this->platform->now();
        $limits = [$this->ipKey($ip) => self::IP_LIMIT, $this->pairKey($username, $ip) => self::PAIR_LIMIT];
        foreach ($limits as $key => $limit) {
            $state = $store->hit($key, self::WINDOW_SECONDS, $now);
            if ($state['hits'] > $limit) {
                throw ApiException::rateLimited($limit, self::WINDOW_SECONDS, $state['expires'] - $now);
            }
        }
    }

    /**
     * @param string $username
     * @param string $ip
     * @return void
     */
    public function succeed($username, $ip)
    {
        $store = $this->platform->getGuardStore();
        $store->forget($this->pairKey($username, $ip));
        $store->refund($this->ipKey($ip));
    }

    private function ipKey($ip)
    {
        return 'login:ip:' . ClientAddress::bucket($ip);
    }

    private function pairKey($username, $ip)
    {
        return 'login:pair:' . mb_strtolower(trim((string)$username), 'UTF-8') . '|' . ClientAddress::bucket($ip);
    }
}

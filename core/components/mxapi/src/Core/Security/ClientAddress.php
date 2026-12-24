<?php

namespace MxApi\Core\Security;

use MxApi\Core\Auth\IpMatcher;

/**
 * Адрес клиента: настоящий IP за прокси и ключ для счётчиков.
 *
 * @internal
 */
class ClientAddress
{
    /**
     * Цепочка X-Forwarded-For читается справа налево: правые адреса дописаны
     * доверенными прокси, первый недоверенный и есть клиент.
     *
     * @param string $remoteAddr
     * @param string $forwarded
     * @param string[] $trustedProxies IP и подсети CIDR.
     * @return string
     */
    public static function resolve($remoteAddr, $forwarded, array $trustedProxies)
    {
        $ip = trim((string)$remoteAddr);
        if ($ip === '' || empty($trustedProxies) || !IpMatcher::matches($ip, $trustedProxies)) {
            return $ip;
        }

        foreach (array_reverse(explode(',', (string)$forwarded)) as $part) {
            $part = trim($part);
            if (filter_var($part, FILTER_VALIDATE_IP) === false) {
                break;
            }
            $ip = $part;
            if (!IpMatcher::matches($part, $trustedProxies)) {
                break;
            }
        }

        return $ip;
    }

    /**
     * Ключ счётчика: у IPv6 одному клиенту принадлежит вся подсеть /64.
     *
     * @param string $ip
     * @return string
     */
    public static function bucket($ip)
    {
        $packed = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? inet_pton($ip) : false;
        if ($packed === false) {
            return (string)$ip;
        }
        if (strpos($packed, str_repeat("\0", 10) . "\xff\xff") === 0) {
            return (string)inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }
}

<?php

namespace MxApi\Core\Security;

/**
 * Скрывает секреты в параметрах перед записью в журнал.
 *
 * @internal
 */
class SecretMask
{
    const PLACEHOLDER = '[скрыто]';
    const MAX_BYTES = 16384;

    const PATTERN = '/pass(word|wd|phrase)|pwd|secret|token|api[_-]?key|authorization|credential|private[_-]?key|cvv|cvc|card[_-]?num/i';

    /**
     * @param array $params
     * @return array
     */
    public static function mask(array $params)
    {
        foreach ($params as $key => $value) {
            if (preg_match(self::PATTERN, (string)$key)) {
                $params[$key] = self::PLACEHOLDER;
            } elseif (is_array($value)) {
                $params[$key] = self::mask($value);
            }
        }

        return $params;
    }

    /**
     * @param array $params
     * @param string[] $allowed
     * @return array Только разрешённые поля: у входа остальное не журналируется.
     */
    public static function only(array $params, array $allowed)
    {
        $result = [];
        foreach ($allowed as $key) {
            if (isset($params[$key]) && is_scalar($params[$key])) {
                $result[$key] = mb_substr((string)$params[$key], 0, 191, 'UTF-8');
            }
        }

        return $result;
    }

    /**
     * @param array $params
     * @return array
     */
    public static function limit(array $params)
    {
        $encoded = json_encode($params, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);
        $bytes = strlen((string)$encoded);
        if ($bytes <= self::MAX_BYTES) {
            return $params;
        }

        $keys = array_map(function ($key) {
            return mb_substr((string)$key, 0, 100, 'UTF-8');
        }, array_slice(array_keys($params), 0, 50));

        return ['_truncated' => true, '_bytes' => $bytes, '_keys' => $keys];
    }
}

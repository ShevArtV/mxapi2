<?php

namespace MxApi\Tests\Fake;

use MxApi\Core\Security\GuardStoreInterface;

/**
 * Хранилище ограничений в памяти: та же семантика, что у SqlGuardStore.
 */
class MemoryGuardStore implements GuardStoreInterface
{
    public $rates = [];
    public $keys = [];

    public function hit($key, $window, $now)
    {
        if (!isset($this->rates[$key]) || $this->rates[$key]['expires'] <= $now) {
            $this->rates[$key] = ['hits' => 0, 'expires' => $now + $window];
        }
        $this->rates[$key]['hits']++;

        return $this->rates[$key];
    }

    public function refund($key)
    {
        if (!empty($this->rates[$key]['hits'])) {
            $this->rates[$key]['hits']--;
        }
    }

    public function forget($key)
    {
        unset($this->rates[$key]);
    }

    public function reserve($key, $fingerprint, $ttl, $now)
    {
        if (isset($this->keys[$key]) && $this->keys[$key]['expires'] > $now) {
            return $this->keys[$key];
        }
        $this->keys[$key] = ['fingerprint' => $fingerprint, 'status' => 0, 'response' => null, 'expires' => $now + $ttl];

        return null;
    }

    public function complete($key, $status, $response, $expires)
    {
        $this->keys[$key] = ['status' => $status, 'response' => $response, 'expires' => $expires] + $this->keys[$key];
    }

    public function release($key)
    {
        unset($this->keys[$key]);
    }

    public function purge($now)
    {
        $before = count($this->rates) + count($this->keys);
        $alive = function ($row) use ($now) {
            return $row['expires'] > $now;
        };
        $this->rates = array_filter($this->rates, $alive);
        $this->keys = array_filter($this->keys, $alive);

        return $before - count($this->rates) - count($this->keys);
    }
}

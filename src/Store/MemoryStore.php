<?php

declare(strict_types=1);

namespace SingleFlight\Store;

/**
 * Simple in-memory storage implementation.
 */
class MemoryStore implements StoreInterface
{
    /** @var array<string, array<string,mixed>>  */
    private array $storage = [];

    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $this->storage[$key] = [
            'value' => $value,
            'expires_at' => $ttl ? time() + $ttl : null,
        ];
        
        return true;
    }

    public function get(string $key): mixed
    {
        if (!$this->has($key)) {
            return null;
        }

        return $this->storage[$key]['value'];
    }

    public function has(string $key): bool
    {
        if (!isset($this->storage[$key])) {
            return false;
        }

        $expiresAt = $this->storage[$key]['expires_at'];
        
        if ($expiresAt !== null && $expiresAt < time()) {
            unset($this->storage[$key]);
            return false;
        }

        return true;
    }

    public function delete(string $key): bool
    {
        unset($this->storage[$key]);
        return true;
    }

    public function clear(): bool
    {
        $this->storage = [];
        return true;
    }
}

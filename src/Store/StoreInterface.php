<?php

declare(strict_types=1);

namespace SingleFlight\Store;

/**
 * Interface for custom storage implementations.
 */
interface StoreInterface
{
    /**
     * Store a value with a key.
     */
    public function set(string $key, mixed $value, ?int $ttl = null): bool;

    /**
     * Retrieve a value by key.
     */
    public function get(string $key): mixed;

    /**
     * Check if a key exists.
     */
    public function has(string $key): bool;

    /**
     * Delete a key.
     */
    public function delete(string $key): bool;

    /**
     * Clear all stored values.
     */
    public function clear(): bool;
}

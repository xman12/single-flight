<?php

declare(strict_types=1);

namespace SingleFlight\Store;

use Predis\Client as RedisClient;
use Predis\ClientInterface;

/**
 * Redis-based storage implementation using Predis.
 */
class RedisStore implements StoreInterface
{
    private ClientInterface $redis;
    private string $prefix;

    /**
     * @param ClientInterface|null $redis Redis client, connection parameters, or null for default
     * @param string $prefix Key prefix for namespacing
     */
    public function __construct(
        ClientInterface|null $redis = null,
        string $prefix = 'single_flight:'
    ) {
        $this->redis = $redis ?? new RedisClient('tcp://127.0.0.1:6379');
        $this->prefix = $prefix;
    }

    /**
     * Get the Redis client instance.
     */
    public function getClient(): ClientInterface
    {
        return $this->redis;
    }

    /**
     * @throws \JsonException
     */
    public function set(string $key, mixed $value, ?int $ttl = null): bool
    {
        $key = $this->getPrefixedKey($key);
        $serialized = json_encode($value, JSON_THROW_ON_ERROR);

        if ($ttl !== null) {
            $result = $this->redis->setex($key, $ttl, $serialized);
        } else {
            $result = $this->redis->set($key, $serialized);
        }

        return $result !== null;
    }

    /**
     * @throws \JsonException
     */
    public function get(string $key): mixed
    {
        $key = $this->getPrefixedKey($key);
        $value = $this->redis->get($key);
        if (null === $value) {
            return null;
        }

        return json_decode($value, true, 512, JSON_THROW_ON_ERROR);
    }

    public function has(string $key): bool
    {
        $key = $this->getPrefixedKey($key);
        return (bool) $this->redis->exists($key);
    }

    public function delete(string $key): bool
    {
        $key = $this->getPrefixedKey($key);
        return (bool) $this->redis->del([$key]);
    }

    public function clear(): bool
    {
        $pattern = $this->prefix . '*';
        $keys = $this->redis->keys($pattern);

        if (empty($keys)) {
            return true;
        }

        return (bool) $this->redis->del($keys);
    }

    /**
     * Get key with prefix.
     */
    private function getPrefixedKey(string $key): string
    {
        return $this->prefix . $key;
    }

    /**
     * Set expiration time for a key.
     */
    public function expire(string $key, int $seconds): bool
    {
        $key = $this->getPrefixedKey($key);
        return (bool) $this->redis->expire($key, $seconds);
    }

    /**
     * Get time to live for a key.
     */
    public function ttl(string $key): int
    {
        $key = $this->getPrefixedKey($key);
        return $this->redis->ttl($key);
    }

    /**
     * Increment a value.
     */
    public function increment(string $key, int $value = 1): int
    {
        $key = $this->getPrefixedKey($key);
        return $this->redis->incrby($key, $value);
    }

    /**
     * Decrement a value.
     */
    public function decrement(string $key, int $value = 1): int
    {
        $key = $this->getPrefixedKey($key);
        return $this->redis->decrby($key, $value);
    }
}

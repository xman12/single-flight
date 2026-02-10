<?php

declare(strict_types=1);

namespace SingleFlight;

use SingleFlight\Exception\SingleFlightException;
use SingleFlight\Store\StoreInterface;

/**
 * Group represents a class of work and creates a space in which
 * units of work can be executed with duplicate suppression.
 */
class Group
{
    private SingleFlight $singleFlight;

    /**
     * @param SingleFlight|null $singleFlight Custom SingleFlight instance
     * @param StoreInterface|null $store Storage implementation (used if singleFlight is null)
     */
    public function __construct(
        ?SingleFlight $singleFlight = null,
        ?StoreInterface $store = null
    ) {
        $this->singleFlight = $singleFlight ?? new SingleFlight($store);
    }

    /**
     * Execute a callable with the given key.
     * Returns the result and a boolean indicating if this call was the one that executed.
     *
     * @template T
     * @param string $key
     * @param callable(): T $fn
     * @param float $timeout Maximum time to wait for lock in seconds
     * @param int|null $ttl Time to live for cached result in seconds
     * @return array{0: T, 1: bool} [result, wasExecuted]
     * @throws SingleFlightException
     */
    public function do(string $key, callable $fn, float $timeout = 30.0, ?int $ttl = null): array
    {
        $wasExecuted = !$this->singleFlight->has($key);
        $result = $this->singleFlight->do($key, $fn, $timeout, $ttl);
        
        return [$result, $wasExecuted];
    }

    /**
     * Forget a specific key or all keys.
     */
    public function forget(?string $key = null): void
    {
        $this->singleFlight->forget($key);
    }

    /**
     * Get the underlying SingleFlight instance.
     */
    public function getSingleFlight(): SingleFlight
    {
        return $this->singleFlight;
    }
}

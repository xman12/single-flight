<?php

declare(strict_types=1);

namespace SingleFlight;

use SingleFlight\Exception\SingleFlightException;
use SingleFlight\Store\StoreInterface;
use SingleFlight\Store\MemoryStore;
use Symfony\Component\Lock\LockFactory;
use Symfony\Component\Lock\Store\FlockStore;
use Throwable;

/**
 * SingleFlight prevents duplicate execution of the same operation.
 * Useful for preventing cache stampede and duplicate expensive operations.
 */
class SingleFlight
{
    private LockFactory $lockFactory;
    private StoreInterface $store;
    private int $defaultTtl;

    /**
     * @param StoreInterface|null $store Storage implementation for caching results
     * @param LockFactory|null $lockFactory Lock factory for synchronization
     * @param int $defaultTtl Default TTL for cached results in seconds (0 = no expiration)
     */
    public function __construct(
        ?StoreInterface $store = null,
        ?LockFactory $lockFactory = null,
        int $defaultTtl = 0
    ) {
        $this->store = $store ?? new MemoryStore();
        $this->lockFactory = $lockFactory ?? new LockFactory(new FlockStore());
        $this->defaultTtl = $defaultTtl;
    }

    /**
     * Execute a callable only once for a given key.
     * If multiple calls with the same key happen simultaneously,
     * only one will execute the callable, others will wait for the result.
     *
     * @template T
     * @param string $key Unique identifier for the operation
     * @param callable(): T $fn Function to execute
     * @param float $timeout Maximum time to wait for lock in seconds
     * @param int|null $ttl Time to live for cached result in seconds (null = use default)
     * @return T
     * @throws SingleFlightException
     */
    public function do(string $key, callable $fn, float $timeout = 30.0, ?int $ttl = null): mixed
    {
        // Check if we already have a result in store
        if ($this->store->has($key)) {
            $cached = $this->store->get($key);

            if (isset($cached['type'])) {
                if ($cached['type'] === 'result') {
                    return $cached['value'];
                } elseif ($cached['type'] === 'error') {
                    throw $cached['exception'];
                }
            }
        }

        $lock = $this->lockFactory->createLock('lock:' . $key, $timeout);

        try {
            if ($lock->acquire(true)) {
                // Double-check after acquiring lock
                if ($this->store->has($key)) {
                    $cached = $this->store->get($key);
                    if (isset($cached['type']) && $cached['type'] === 'result') {
                        $lock->release();
                        return $cached['value'];
                    }
                }

                try {
                    $result = $fn();
                    
                    $ttlToUse = $ttl ?? $this->defaultTtl;
                    $this->store->set(
                        $key,
                        ['type' => 'result', 'value' => $result],
                        $ttlToUse > 0 ? $ttlToUse : null
                    );
                    
                    return $result;
                } catch (Throwable $e) {
                    $exception = new SingleFlightException(
                        "Error executing function for key '{$key}': {$e->getMessage()}",
                        0,
                        $e
                    );
                    
                    $ttlToUse = $ttl ?? $this->defaultTtl;
                    $this->store->set(
                        $key,
                        ['type' => 'error', 'exception' => $exception],
                        $ttlToUse > 0 ? $ttlToUse : null
                    );
                    
                    throw $exception;
                } finally {
                    $lock->release();
                }
            } else {
                throw new SingleFlightException("Failed to acquire lock for key '$key'");
            }
        } catch (SingleFlightException $e) {
            throw $e;
        } catch (Throwable $e) {
            throw new SingleFlightException(
                "Unexpected error in SingleFlight: {$e->getMessage()}",
                0,
                $e
            );
        }
    }

    /**
     * Clear cached results for a specific key or all keys.
     */
    public function forget(?string $key = null): void
    {
        if ($key === null) {
            $this->store->clear();
        } else {
            $this->store->delete($key);
        }
    }

    /**
     * Check if a result exists for a given key.
     */
    public function has(string $key): bool
    {
        return $this->store->has($key);
    }

    /**
     * Get the underlying store instance.
     */
    public function getStore(): StoreInterface
    {
        return $this->store;
    }
}

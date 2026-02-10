<?php

declare(strict_types=1);

namespace SingleFlight\Tests;

use PHPUnit\Framework\TestCase;
use SingleFlight\SingleFlight;
use SingleFlight\Store\RedisStore;
use Predis\Client;

class SingleFlightWithRedisTest extends TestCase
{
    private ?RedisStore $store = null;
    private ?SingleFlight $singleFlight = null;

    protected function setUp(): void
    {
        try {
            $redis = new Client([
                'scheme' => 'tcp',
                'host'   => '127.0.0.1',
                'port'   => 6379,
            ]);
            $redis->ping();
            
            $this->store = new RedisStore($redis, 'sf_test:');
            $this->store->clear();
            
            $this->singleFlight = new SingleFlight($this->store);
        } catch (\Exception $e) {
            $this->markTestSkipped('Redis is not available: ' . $e->getMessage());
        }
    }

    protected function tearDown(): void
    {
        if ($this->store) {
            $this->store->clear();
        }
    }

    public function testBasicExecutionWithRedis(): void
    {
        $counter = 0;
        
        $result = $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'result';
        });

        $this->assertEquals('result', $result);
        $this->assertEquals(1, $counter);
    }

    public function testResultCachingInRedis(): void
    {
        $counter = 0;
        
        $result1 = $this->singleFlight->do('cache-key', function() use (&$counter) {
            $counter++;
            return 'cached-result';
        });

        // Create a new instance to simulate different process
        $newSingleFlight = new SingleFlight($this->store);
        
        $result2 = $newSingleFlight->do('cache-key', function() use (&$counter) {
            $counter++;
            return 'different-result';
        });

        $this->assertEquals('cached-result', $result1);
        $this->assertEquals('cached-result', $result2);
        $this->assertEquals(1, $counter, 'Function should only execute once across instances');
    }

    public function testTtlExpiration(): void
    {
        $counter = 0;
        
        $this->singleFlight->do('ttl-key', function() use (&$counter) {
            $counter++;
            return 'result';
        }, 30.0, 1); // 1 second TTL

        $this->assertTrue($this->singleFlight->has('ttl-key'));
        
        sleep(2);
        
        $this->assertFalse($this->singleFlight->has('ttl-key'));
        
        $this->singleFlight->do('ttl-key', function() use (&$counter) {
            $counter++;
            return 'new-result';
        });

        $this->assertEquals(2, $counter, 'Function should execute again after TTL expiration');
    }

    public function testForgetClearsRedisCache(): void
    {
        $counter = 0;
        
        $this->singleFlight->do('forget-key', function() use (&$counter) {
            $counter++;
            return 'result';
        });

        $this->assertTrue($this->store->has('forget-key'));
        
        $this->singleFlight->forget('forget-key');
        
        $this->assertFalse($this->store->has('forget-key'));
    }

    public function testComplexDataTypesInRedis(): void
    {
        $complexData = [
            'users' => [
                ['id' => 1, 'name' => 'John'],
                ['id' => 2, 'name' => 'Jane'],
            ],
            'metadata' => [
                'total' => 2,
                'timestamp' => time(),
            ],
        ];
        
        $result = $this->singleFlight->do('complex-data', function() use ($complexData) {
            return $complexData;
        });

        $this->assertEquals($complexData, $result);
        
        // Create new instance to test deserialization
        $newSingleFlight = new SingleFlight($this->store);
        
        $result2 = $newSingleFlight->do('complex-data', function() {
            return 'should not execute';
        });

        $this->assertEquals($complexData, $result2);
    }

    public function testDefaultTtl(): void
    {
        $singleFlight = new SingleFlight($this->store, null, 2); // 2 seconds default TTL
        
        $singleFlight->do('default-ttl-key', function() {
            return 'result';
        });

        $this->assertTrue($singleFlight->has('default-ttl-key'));
        
        sleep(3);
        
        $this->assertFalse($singleFlight->has('default-ttl-key'));
    }
}

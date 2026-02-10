<?php

declare(strict_types=1);

namespace SingleFlight\Tests;

use PHPUnit\Framework\TestCase;
use SingleFlight\Store\RedisStore;
use Predis\Client;

class RedisStoreTest extends TestCase
{
    private RedisStore $store;
    private Client $redis;

    protected function setUp(): void
    {
        // Try to connect to Redis, skip tests if not available
        try {
            $this->redis = new Client([
                'scheme' => 'tcp',
                'host'   => '127.0.0.1',
                'port'   => 6379,
            ]);
            $this->redis->ping();
        } catch (\Exception $e) {
            $this->markTestSkipped('Redis is not available: ' . $e->getMessage());
        }

        $this->store = new RedisStore($this->redis, 'test:');
        $this->store->clear();
    }

    protected function tearDown(): void
    {
        if (isset($this->store)) {
            $this->store->clear();
        }
    }

    public function testSetAndGet(): void
    {
        $this->store->set('key1', 'value1');
        $this->assertEquals('value1', $this->store->get('key1'));
    }

    public function testSetWithTtl(): void
    {
        $this->store->set('key2', 'value2', 1);
        $this->assertEquals('value2', $this->store->get('key2'));
        
        sleep(2);
        
        $this->assertNull($this->store->get('key2'));
    }

    public function testHas(): void
    {
        $this->assertFalse($this->store->has('key3'));
        $this->store->set('key3', 'value3');
        $this->assertTrue($this->store->has('key3'));
    }

    public function testDelete(): void
    {
        $this->store->set('key4', 'value4');
        $this->assertTrue($this->store->has('key4'));
        $this->store->delete('key4');
        $this->assertFalse($this->store->has('key4'));
    }

    public function testClear(): void
    {
        $this->store->set('key5', 'value5');
        $this->store->set('key6', 'value6');
        
        $this->assertTrue($this->store->has('key5'));
        $this->assertTrue($this->store->has('key6'));
        
        $this->store->clear();
        
        $this->assertFalse($this->store->has('key5'));
        $this->assertFalse($this->store->has('key6'));
    }

    public function testComplexDataTypes(): void
    {
        $data = [
            'string' => 'test',
            'number' => 42,
            'array' => [1, 2, 3],
            'nested' => ['key' => 'value'],
        ];
        
        $this->store->set('complex', $data);
        
        $this->assertEquals($data, $this->store->get('complex'));
    }

    public function testExpire(): void
    {
        $this->store->set('key7', 'value7');
        $this->store->expire('key7', 1);
        
        $this->assertTrue($this->store->has('key7'));
        
        sleep(2);
        
        $this->assertFalse($this->store->has('key7'));
    }

    public function testTtl(): void
    {
        $this->store->set('key8', 'value8', 10);
        
        $ttl = $this->store->ttl('key8');
        
        $this->assertGreaterThan(0, $ttl);
        $this->assertLessThanOrEqual(10, $ttl);
    }

    public function testIncrement(): void
    {
        $this->store->set('counter', 0);
        
        $this->assertEquals(1, $this->store->increment('counter'));
        $this->assertEquals(3, $this->store->increment('counter', 2));
    }

    public function testDecrement(): void
    {
        $this->store->set('counter2', 10);
        
        $this->assertEquals(9, $this->store->decrement('counter2'));
        $this->assertEquals(7, $this->store->decrement('counter2', 2));
    }

    public function testPrefixIsolation(): void
    {
        $store1 = new RedisStore($this->redis, 'prefix1:');
        $store2 = new RedisStore($this->redis, 'prefix2:');
        
        $store1->set('key', 'value1');
        $store2->set('key', 'value2');
        
        $this->assertEquals('value1', $store1->get('key'));
        $this->assertEquals('value2', $store2->get('key'));
        
        $store1->clear();
        
        $this->assertFalse($store1->has('key'));
        $this->assertTrue($store2->has('key'));
        
        $store2->clear();
    }
}

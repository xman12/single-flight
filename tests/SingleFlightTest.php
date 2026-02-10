<?php

declare(strict_types=1);

namespace SingleFlight\Tests;

use PHPUnit\Framework\TestCase;
use SingleFlight\SingleFlight;
use SingleFlight\Exception\SingleFlightException;

class SingleFlightTest extends TestCase
{
    private SingleFlight $singleFlight;

    protected function setUp(): void
    {
        $this->singleFlight = new SingleFlight();
    }

    public function testBasicExecution(): void
    {
        $counter = 0;
        
        $result = $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'result';
        });

        $this->assertEquals('result', $result);
        $this->assertEquals(1, $counter);
    }

    public function testDuplicateCallsReturnCachedResult(): void
    {
        $counter = 0;
        
        $result1 = $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'result';
        });

        $result2 = $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'different result';
        });

        $this->assertEquals('result', $result1);
        $this->assertEquals('result', $result2);
        $this->assertEquals(1, $counter, 'Function should only execute once');
    }

    public function testForgetClearsCache(): void
    {
        $counter = 0;
        
        $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'result';
        });

        $this->singleFlight->forget('test-key');

        $this->singleFlight->do('test-key', function() use (&$counter) {
            $counter++;
            return 'new result';
        });

        $this->assertEquals(2, $counter, 'Function should execute twice after forget');
    }

    public function testHasMethod(): void
    {
        $this->assertFalse($this->singleFlight->has('test-key'));

        $this->singleFlight->do('test-key', fn() => 'result');

        $this->assertTrue($this->singleFlight->has('test-key'));
    }

    public function testExceptionHandling(): void
    {
        $this->expectException(SingleFlightException::class);

        $this->singleFlight->do('error-key', function() {
            throw new \RuntimeException('Test error');
        });
    }

    public function testExceptionCaching(): void
    {
        $counter = 0;

        try {
            $this->singleFlight->do('error-key', function() use (&$counter) {
                $counter++;
                throw new \RuntimeException('Test error');
            });
        } catch (SingleFlightException $e) {
            // Expected
        }

        try {
            $this->singleFlight->do('error-key', function() use (&$counter) {
                $counter++;
                return 'should not execute';
            });
        } catch (SingleFlightException $e) {
            // Expected - should throw cached exception
        }

        $this->assertEquals(1, $counter, 'Function should only execute once even on error');
    }
}

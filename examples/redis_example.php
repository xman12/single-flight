<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use SingleFlight\SingleFlight;
use SingleFlight\Store\RedisStore;
use Predis\Client;

// Example 1: Basic Redis usage
echo "=== Example 1: Basic Redis Usage ===\n";

$redis = new Client([
    'scheme' => 'tcp',
    'host'   => '127.0.0.1',
    'port'   => 6379,
]);

$store = new RedisStore($redis, 'example:');
$sf = new SingleFlight($store);

$counter = 0;

// First call - will execute the function
$result1 = $sf->do('fetch-user-1', function() use (&$counter) {
    $counter++;
    echo "Fetching user from database...\n";
    sleep(1); // Simulate slow database query
    return ['id' => 1, 'name' => 'John Doe', 'email' => 'john@example.com'];
});

echo "Result 1: " . json_encode($result1) . "\n";
echo "Counter: $counter\n\n";

// Second call - will use cached result from Redis
$result2 = $sf->do('fetch-user-1', function() use (&$counter) {
    $counter++;
    echo "This should not execute!\n";
    return ['id' => 1, 'name' => 'Different User'];
});

echo "Result 2: " . json_encode($result2) . "\n";
echo "Counter: $counter (should still be 1)\n\n";

// Example 2: TTL (Time To Live)
echo "=== Example 2: Using TTL ===\n";

$sf->do('temp-data', function() {
    echo "Storing temporary data...\n";
    return 'This will expire in 5 seconds';
}, 30.0, 5); // 5 seconds TTL

echo "Data stored with 5 second TTL\n";
echo "Has temp-data: " . ($sf->has('temp-data') ? 'yes' : 'no') . "\n";

sleep(6);

echo "After 6 seconds...\n";
echo "Has temp-data: " . ($sf->has('temp-data') ? 'yes' : 'no') . "\n\n";

// Example 3: Sharing results between processes
echo "=== Example 3: Cross-Process Caching ===\n";

$sf1 = new SingleFlight(new RedisStore($redis, 'shared:'));
$sf2 = new SingleFlight(new RedisStore($redis, 'shared:'));

$sf1->do('shared-key', function() {
    echo "Process 1: Computing expensive result...\n";
    return 'Shared result from process 1';
});

$result = $sf2->do('shared-key', function() {
    echo "Process 2: This should not execute!\n";
    return 'Different result';
});

echo "Process 2 got: $result\n\n";

// Example 4: Default TTL
echo "=== Example 4: Default TTL ===\n";

$sfWithDefaultTtl = new SingleFlight(
    new RedisStore($redis, 'ttl:'),
    null,
    10 // Default TTL of 10 seconds
);

$sfWithDefaultTtl->do('auto-expire', function() {
    echo "This will automatically expire after 10 seconds\n";
    return 'Auto-expiring data';
});

echo "Data stored (will expire in 10 seconds by default)\n\n";

// Example 5: Preventing cache stampede
echo "=== Example 5: Preventing Cache Stampede ===\n";

$sf->forget(); // Clear all cache

// Simulate multiple concurrent requests
$processes = [];
for ($i = 1; $i <= 3; $i++) {
    $processes[] = function() use ($i, $redis) {
        $sf = new SingleFlight(new RedisStore($redis, 'stampede:'));
        
        echo "Request $i: Starting...\n";
        $result = $sf->do('expensive-query', function() use ($i) {
            echo "Request $i: Actually executing query (should happen only once)...\n";
            sleep(2); // Simulate expensive operation
            return 'Expensive result';
        });
        echo "Request $i: Got result: $result\n";
    };
}

// In real scenario, these would be separate processes
// For demo, we just call them sequentially
foreach ($processes as $i => $process) {
    echo "\nSimulating request " . ($i + 1) . ":\n";
    $process();
}

echo "\n=== Cleanup ===\n";
$store->clear();
echo "All cache cleared\n";

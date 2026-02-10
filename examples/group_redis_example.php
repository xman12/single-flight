<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use SingleFlight\Group;
use SingleFlight\Store\RedisStore;
use Predis\Client;

echo "=== Group with Redis Example ===\n\n";

$redis = new Client([
    'scheme' => 'tcp',
    'host'   => '127.0.0.1',
    'port'   => 6379,
]);

$store = new RedisStore($redis, 'group_example:');
$store->clear();

$group = new Group(null, $store);

// First call
echo "First call:\n";
[$result1, $wasExecuted1] = $group->do('api-call', function() {
    echo "Executing expensive API call...\n";
    sleep(1);
    return ['status' => 'success', 'data' => ['value' => 42]];
});

echo "Result: " . json_encode($result1) . "\n";
echo "Was executed: " . ($wasExecuted1 ? 'yes' : 'no') . "\n\n";

// Second call - will use cached result
echo "Second call:\n";
[$result2, $wasExecuted2] = $group->do('api-call', function() {
    echo "This should not execute!\n";
    return ['status' => 'error'];
});

echo "Result: " . json_encode($result2) . "\n";
echo "Was executed: " . ($wasExecuted2 ? 'yes' : 'no') . "\n\n";

// Create new group with same store (simulating different process)
echo "Third call from different 'process':\n";
$group2 = new Group(null, $store);
[$result3, $wasExecuted3] = $group2->do('api-call', function() {
    echo "This should not execute either!\n";
    return ['status' => 'error'];
});

echo "Result: " . json_encode($result3) . "\n";
echo "Was executed: " . ($wasExecuted3 ? 'yes' : 'no') . "\n\n";

// With TTL
echo "Call with TTL:\n";
[$result4, $wasExecuted4] = $group->do('temp-api-call', function() {
    echo "Executing API call with TTL...\n";
    return ['expires' => 'soon'];
}, 30.0, 3); // 3 seconds TTL

echo "Result: " . json_encode($result4) . "\n";
echo "Was executed: " . ($wasExecuted4 ? 'yes' : 'no') . "\n";

echo "\nWaiting 4 seconds for TTL to expire...\n";
sleep(4);

echo "\nAfter TTL expiration:\n";
[$result5, $wasExecuted5] = $group->do('temp-api-call', function() {
    echo "Executing API call again after expiration...\n";
    return ['new' => 'data'];
});

echo "Result: " . json_encode($result5) . "\n";
echo "Was executed: " . ($wasExecuted5 ? 'yes' : 'no') . "\n\n";

echo "=== Cleanup ===\n";
$store->clear();
echo "Cache cleared\n";

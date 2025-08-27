<?php

include_once 'oracle_utils.php';

const BENCHMARK_ITERATIONS = 20;

function benchmark_reconnect_each_time(): float {
    $start = microtime(true);
    for ($i = 0; $i < BENCHMARK_ITERATIONS; $i++) {
        $result = getOracleRowsWithErrors("SELECT 1 FROM DUAL");
    }
    return (microtime(true) - $start) * 1000;
}

function benchmark_persisted_connection(): float {
    $conn = connectToOracle('dashboard');
    if (!$conn) {
        echo "Failed to connect to Oracle for persistent test";
        return 0;
    }

    $start = microtime(true);
    for ($i = 0; $i < BENCHMARK_ITERATIONS; $i++) {
        $result = getOracleRowsWithErrors("SELECT 1 FROM DUAL", [], '', $conn);
    }

    disconnect(null, $conn);
    return (microtime(true) - $start) * 1000;
}

$time_reconnect = benchmark_reconnect_each_time();
$time_persisted = benchmark_persisted_connection();

echo "<h2>Oracle Connection Microbenchmark</h2>";
echo "<p><strong>Reconnect Each Time:</strong> " . round($time_reconnect, 1) . " ms for " . BENCHMARK_ITERATIONS . " iterations</p>";
echo "<p><strong>Persisted Connection:</strong> " . round($time_persisted, 1) . " ms for " . BENCHMARK_ITERATIONS . " iterations</p>";
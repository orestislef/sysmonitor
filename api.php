<?php
header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');

/**
 * System Monitor API
 * Returns CPU, RAM, and Network metrics
 */

function getSystemMetrics() {
    $metrics = [
        'cpu' => getCPUUsage(),
        'cpu_cores' => getCPUCores(),
        'memory' => getMemoryUsage(),
        'network' => getNetworkUsage(),
        'timestamp' => time()
    ];

    return $metrics;
}

/**
 * Get CPU usage percentage
 */
function getCPUUsage() {
    // Read /proc/stat for CPU usage
    $stat1 = file_get_contents('/proc/stat');
    usleep(100000); // Wait 100ms
    $stat2 = file_get_contents('/proc/stat');

    $info1 = explode("\n", $stat1);
    $info2 = explode("\n", $stat2);

    $data1 = explode(' ', preg_replace('/\s+/', ' ', $info1[0]));
    $data2 = explode(' ', preg_replace('/\s+/', ' ', $info2[0]));

    $total1 = array_sum(array_slice($data1, 1));
    $total2 = array_sum(array_slice($data2, 1));

    $idle1 = $data1[4];
    $idle2 = $data2[4];

    $totalDiff = $total2 - $total1;
    $idleDiff = $idle2 - $idle1;

    $cpuUsage = 100 - (($idleDiff / $totalDiff) * 100);

    return round($cpuUsage, 2);
}

/**
 * Get number of CPU cores
 */
function getCPUCores() {
    return intval(shell_exec('nproc'));
}

/**
 * Get memory usage information
 */
function getMemoryUsage() {
    $meminfo = file_get_contents('/proc/meminfo');
    preg_match_all('/^(\w+):\s+(\d+)/m', $meminfo, $matches);

    $info = array_combine($matches[1], $matches[2]);

    $total = $info['MemTotal'];
    $free = $info['MemFree'];
    $available = $info['MemAvailable'];
    $buffers = $info['Buffers'];
    $cached = $info['Cached'];

    $used = $total - $available;
    $percent = ($used / $total) * 100;

    return [
        'total' => $total * 1024, // Convert to bytes
        'used' => $used * 1024,
        'free' => $available * 1024,
        'percent' => round($percent, 2)
    ];
}

/**
 * Get network usage (upload/download speeds)
 */
function getNetworkUsage() {
    $cacheFile = '/tmp/sysmonitor_network.cache';
    $currentTime = microtime(true);

    // Get network interface stats
    $netDev = file_get_contents('/proc/net/dev');
    $lines = explode("\n", $netDev);

    $totalRx = 0;
    $totalTx = 0;

    foreach ($lines as $line) {
        if (strpos($line, ':') === false) continue;

        // Skip loopback interface
        if (strpos($line, 'lo:') !== false) continue;

        $parts = preg_split('/\s+/', trim($line));
        if (count($parts) < 10) continue;

        // RX bytes is at index 1, TX bytes at index 9
        $totalRx += intval($parts[1]);
        $totalTx += intval($parts[9]);
    }

    // Calculate speeds
    $rxSpeed = 0;
    $txSpeed = 0;

    // Read previous values from cache file
    if (file_exists($cacheFile)) {
        $cached = json_decode(file_get_contents($cacheFile), true);
        if ($cached && isset($cached['rx']) && isset($cached['tx']) && isset($cached['time'])) {
            $lastRx = $cached['rx'];
            $lastTx = $cached['tx'];
            $lastTime = $cached['time'];

            $timeDiff = $currentTime - $lastTime;

            // Only calculate if time difference is reasonable (between 0.1 and 10 seconds)
            if ($timeDiff > 0.1 && $timeDiff < 10) {
                $rxSpeed = ($totalRx - $lastRx) / $timeDiff; // bytes per second
                $txSpeed = ($totalTx - $lastTx) / $timeDiff;
            }
        }
    }

    // Store current values for next call
    file_put_contents($cacheFile, json_encode([
        'rx' => $totalRx,
        'tx' => $totalTx,
        'time' => $currentTime
    ]));

    // Convert to KB/s
    return [
        'download' => round($rxSpeed / 1024, 2),
        'upload' => round($txSpeed / 1024, 2),
        'total_rx' => $totalRx,
        'total_tx' => $totalTx
    ];
}

// Main execution
try {
    $metrics = getSystemMetrics();
    echo json_encode($metrics, JSON_PRETTY_PRINT);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode([
        'error' => $e->getMessage()
    ], JSON_PRETTY_PRINT);
}

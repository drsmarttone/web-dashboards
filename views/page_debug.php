<html>
<head>
    <meta charset="UTF-8">
    <title>Dashboard Debug</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background: #f5f5f5; }
        .container { max-width: 1000px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; }
        .debug-section { margin: 20px 0; padding: 15px; border-left: 4px solid #007bff; background: #f8f9fa; }
        table { width: 100%; border-collapse: collapse; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 12px; text-align: left; }
        th { background: #f2f2f2; }
        .success { color: #28a745; font-weight: bold; }
        .error { color: #dc3545; font-weight: bold; }
        .info { color: #17a2b8; font-weight: bold; }
        pre { background: #f8f9fa; padding: 15px; border-radius: 4px; overflow-x: auto; }
    </style>
</head>
<body>
<div class="container">
    <h1>🔍 Dashboard Debug Information</h1>

    <div class="debug-section">
        <h2>Client Detection</h2>
        <table>
            <tr><th>Property</th><th>Value</th></tr>
            <?php
            $client_ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
            $host = gethostbyaddr($client_ip);
            $clientName = ($host !== $client_ip) ? explode('.', $host)[0] : $client_ip;
            $final_client = str_replace('-', '_', $clientName);
            ?>
            <tr><td>Client IP</td><td><code><?= htmlspecialchars($client_ip) ?></code></td></tr>
            <tr><td>Reverse DNS</td><td><code><?= htmlspecialchars($host) ?></code></td></tr>
            <tr><td>Extracted Hostname</td><td><code><?= htmlspecialchars($clientName) ?></code></td></tr>
            <tr><td>Final Client Name</td><td><code><?= htmlspecialchars($final_client) ?></code></td></tr>
            <tr><td>Global Client</td><td><code><?= htmlspecialchars($GLOBALS['client']) ?></code></td></tr>
        </table>
    </div>

    <div class="debug-section">
        <h2>Database Connectivity</h2>
        <?php
        try {
            if (function_exists('getviasql')) {
                $test_query = "SELECT PC_NAME FROM PC_FUNCTION WHERE PC_NAME = :client";
                $result = getviasql($test_query, [':client' => $GLOBALS['client']]);

                if ($result) {
                    echo '<p class="success">✅ Database connection successful</p>';
                    echo '<p>Found client in PC_FUNCTION: <code>' . htmlspecialchars($result) . '</code></p>';
                } else {
                    echo '<p class="error">❌ Client not found in PC_FUNCTION table</p>';
                    echo '<p>Searched for: <code>' . htmlspecialchars($GLOBALS['client']) . '</code></p>';
                }
            } else {
                echo '<p class="error">❌ Database function getviasql() not available</p>';
            }
        } catch (Exception $e) {
            echo '<p class="error">❌ Database error: ' . htmlspecialchars($e->getMessage()) . '</p>';
        }
        ?>
    </div>

    <div class="debug-section">
        <h2>Dashboard Data Test</h2>
        <?php
        try {
            $dashboard_data = getClientJSON();
            if ($dashboard_data) {
                $decoded = json_decode($dashboard_data, true);
                if (json_last_error() === JSON_ERROR_NONE) {
                    echo '<p class="success">✅ Dashboard data retrieved successfully</p>';
                    echo '<p>Data rows: ' . (is_array($decoded) ? count($decoded) : 'Invalid format') . '</p>';

                    if (is_array($decoded) && count($decoded) > 0) {
                        echo '<p>Sample data structure:</p>';
                        echo '<pre>' . htmlspecialchars(json_encode(array_slice($decoded, 0, 2), JSON_PRETTY_PRINT)) . '</pre>';
                    }
                } else {
                    echo '<p class="error">❌ Invalid JSON data: ' . json_last_error_msg() . '</p>';
                }
            } else {
                echo '<p class="error">❌ No dashboard data retrieved</p>';
            }
        } catch (Exception $e) {
            echo '<p class="error">❌ Dashboard data error: ' . htmlspecialchars($e->getMessage()) . '</p>';
        }
        ?>
    </div>

    <div class="debug-section">
        <h2>Next Steps</h2>
        <ul>
            <li>If client detection is wrong, check your hostname/DNS setup</li>
            <li>If database connection fails, verify Oracle connection</li>
            <li>If client not found in PC_FUNCTION, add the client record</li>
            <li>If dashboard data fails, check your SQL query and DASHBOARD_DEFS table</li>
        </ul>
        <p>
            <a href="psd.php" style="background: #007bff; color: white; padding: 10px 20px; border-radius: 4px; text-decoration: none;">🔄 Try Dashboard</a>
        </p>
    </div>
</div>
</body>
</html>

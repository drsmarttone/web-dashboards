<?php

include_once 'cache_controller.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$cleared = false;

// Handle POST-based cache clear
if (!empty($_POST['clear'])) {
    foreach (array_keys($_SESSION) as $key) {
        if (preg_match('/^(cohort|segment)_.*$/', $key)) {
            unset($_SESSION[$key]);
        }
    }
    $_SESSION['cache_cleared'] = true;
    header("Location: " . strtok($_SERVER['REQUEST_URI'], '?'));
    exit;
}

// Show confirmation once after redirect
if (!empty($_SESSION['cache_cleared'])) {
    $cleared = true;
    unset($_SESSION['cache_cleared']);
}

// Collect current cache entries
$now = time();
$results = [];

foreach ($_SESSION as $key => $value) {
    if (!str_ends_with($key, '_time')) {
        continue;
    }

    if (preg_match('/^(cohort)_(\d+)_time$/', $key, $matches)) {
        [, $type, $ward_cd] = $matches;
        $label = '(cohort)';
        $data_key = "cohort_$ward_cd";
    } elseif (preg_match('/^(segment)_(.+)_(\d+)_time$/', $key, $matches)) {
        [, $type, $label, $ward_cd] = $matches;
        $data_key = "segment_{$label}_{$ward_cd}";
    } else {
        continue;
    }

    $cached_at = $_SESSION[$key];
    $age = $now - $cached_at;

    $results[] = [
        'Type' => $type,
        'Ward' => $ward_cd,
        'Label' => $label,
        'Age (s)' => $age,
        'Data Key' => $data_key,
        'Size' => is_array($_SESSION[$data_key] ?? null) ? count($_SESSION[$data_key]) : 'N/A',
    ];
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Dashboard Cache Inspection</title>
    <style>
        table { border-collapse: collapse; margin: 2em auto; }
        th, td { border: 1px solid #888; padding: 6px 12px; }
        th { background: #f0f0f0; }
        body { font-family: sans-serif; padding: 20px; }
        .center { text-align: center; margin-top: 20px; }
        .notice { text-align: center; color: green; font-weight: bold; }
    </style>
</head>
<body>
    <h2>Current Cache Entries</h2>

    <?php if ($cleared): ?>
        <p class="notice">✅ Cache cleared.</p>
    <?php endif; ?>

    <form method="post" class="center">
        <button type="submit" name="clear" value="1">Clear Cache</button>
    </form>

    <table>
        <tr>
            <th>Type</th>
            <th>Ward</th>
            <th>Label</th>
            <th>Age (seconds)</th>
            <th>Data Key</th>
            <th>Entry Count</th>
        </tr>
        <?php foreach ($results as $row): ?>
            <tr>
                <?php foreach ($row as $cell): ?>
                    <td><?= htmlspecialchars((string)$cell) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>
</body>
</html>
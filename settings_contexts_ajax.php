<?php
// settings_contexts_ajax.php
// Returns ONLY inner HTML for #context_inputs_container

require_once __DIR__ . '/sqlite_utils.php';
require_once __DIR__ . '/settings_context_sqlite.php';

// tiny helper (dup of your test page)
function getDashboardGroupSQLSQLite_local(int $dashboardId): ?string {
    $res = getLocalRowsWithErrors("SELECT group_sql FROM dashboards WHERE id = ? LIMIT 1", [$dashboardId], 'dash_group_sql');
    if ($res['error']) { throw new RuntimeException($res['error']); }
    $rows = $res['rows'] ?? [];
    return $rows[0]['group_sql'] ?? null;
}

header('Content-Type: text/html; charset=UTF-8');

$dashboardId = isset($_GET['dashboard_id']) ? (int)$_GET['dashboard_id'] : 0;
$client      = isset($_GET['client']) ? (string)$_GET['client'] : 'default';

// Optional: basic CSRF presence check if you want
// $csrf = $_GET['csrf_token'] ?? '';

try {
    if ($dashboardId <= 0) {
        echo '<p><em>No dashboard selected.</em></p>';
        exit;
    }

    $group_sql = getDashboardGroupSQLSQLite_local($dashboardId);
    if ($group_sql === null || $group_sql === '') {
        echo '<p><em>Dashboard has no group SQL.</em></p>';
        exit;
    }

    // Extract required inputs
    $required = extractRequiredInputsFromSQL($group_sql);
    if (empty($required)) {
        // echo '<p><em>No inputs required for this dashboard.</em></p>';
        exit;
    }

    // Split into present vs missing definitions
    $defsAll = getContextDefinitionsSQLite(); // indexed by lowercase name
    $present = [];
    $missing = [];
    foreach ($required as $name) {
        $key = strtolower($name);
        if (isset($defsAll[$key])) $present[$key] = $defsAll[$key]; else $missing[] = $name;
    }

    // Show missing definitions (config error)
    if (!empty($missing)) {
        echo '<div>';
        echo '<p style="color:#b00;"><strong>Missing context definitions:</strong></p><ul>';
        foreach ($missing as $m) echo '<li>' . htmlspecialchars($m) . '</li>';
        echo '</ul></div>';
        // Continue to render any that are present
    }

    if (empty($present)) {
        // nothing renderable
        exit;
    }

    // Load saved values for this client
    $saved = [];
    try { $saved = getClientContextValuesSQLite($client, array_keys($present)); } catch (Throwable $e) { $saved = []; }

    // Render a compact form fragment (inputs only). The outer form is your settings form.
    foreach ($present as $n => $def) {
        $label = htmlspecialchars($def['label'] ?: $def['name']);
        $id    = 'ctx_' . $n;
        $current = $saved[$n] ?? '';

        echo '<div style="margin:6px 0;">';
        echo '<label for="'.htmlspecialchars($id).'">'.$label.':</label><br>';

        try {
            $opts = getContextOptionsSQLite($def['name'], null, 100);
        } catch (Throwable $e) {
            $opts = null;
            echo '<p style="color:#b00;margin:4px 0 0 0;"><strong>Error:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
        }

        if (is_array($opts)) {
            // Render select when options are available
            echo '<select id="'.htmlspecialchars($id).'" name="ctx['.htmlspecialchars($n).']" '.($opts ? '' : 'disabled').'>';
            echo '<option value="">-- select --</option>';
            foreach ($opts as $o) {
                $val = (string)($o['value'] ?? '');
                $lab = (string)($o['label'] ?? $val);
                $sel = ($current !== '' && (string)$current === $val) ? ' selected' : '';
                echo '<option value="'.htmlspecialchars($val).'"'.$sel.'>'.htmlspecialchars($lab).'</option>';
            }
            echo '</select>';
        } else {
            // Fallback to text/number
            $type = ($def['type'] === 'number') ? 'number' : 'text';
            echo '<input type="'.$type.'" id="'.htmlspecialchars($id).'" name="ctx['.htmlspecialchars($n).']" value="'.htmlspecialchars((string)$current).'">';
        }

        echo '</div>';
    }

} catch (Throwable $e) {
    http_response_code(500);
    echo '<p style="color:#b00;"><strong>Failed to build inputs:</strong> ' . htmlspecialchars($e->getMessage()) . '</p>';
}
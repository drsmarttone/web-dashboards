<?php

/*
CONFIG & REQUIRED FILES
*/

header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Cache-Control: post-check=0, pre-check=0", false);
header("Pragma: no-cache");

file_put_contents(__DIR__ . '/dashboard_test.log', '');
ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard_test.log');
error_log("=== NEW LOG ENTRIES START ===");
error_reporting(E_ALL);

// Cookie-based debug flags
define('develop_mode', !empty($_COOKIE['develop_mode']));
define('DISABLE_CACHE', !empty($_COOKIE['disable_cache']));

// Toggle for CTE-based cohort pattern
define('COHORT_QUERY_PASSTHROUGH', true);
define('COHORT_FILTER', false);

define('CACHE_DIR', __DIR__ . '/cache'); 

include_once 'dashboard_shared_utils.php';
include_once 'settings_utils.php';
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'settings_context_sqlite.php';
require_once 'performance_logger.php';
require_once 'helpers/view.php';

// Entry point setup
$client = getClientName() ?? $_COOKIE['client'] ?? 'unknown_client';

// Write $client to cookie if not already set (10-year expiry)
if (!isset($_COOKIE['client']) || $_COOKIE['client'] !== $client) {
    setcookie('client', $client, time() + (10 * 365 * 24 * 60 * 60), '/');
}



/* 
MAIN ENTRYPOINT FUNCTION
*/

try {
    render_modular_dashboard($client);
} catch (Exception $e) {
    error_log("Dashboard test error: " . $e->getMessage());
    echo "<div class='error'>Something went wrong: " . htmlspecialchars($e->getMessage()) . "</div>";
}

function render_modular_dashboard(string $client): void {

    // === Load dashboard layout (or skip if unconfigured)

    perfStart("load structure");

    // Use SQLite-based context retrieval (legacy globals still returned)
    $context = getDashboardContextSQLite($client);
    $context['dashboards'] = getAllDashboardTypesSQLite();

    $warning = null;
    $dashboard_id = $context['dashboard_id'];

    if (!$dashboard_id) {
        $warning = "This client is not yet configured. Use the ⚙️ Settings button above to assign a dashboard.";
    } else {
        $structure = getDashboardStructure($dashboard_id);
        $column_keys = array_filter(array_keys($structure), fn($k) => $k[0] !== '_');
        if (empty($column_keys)) {
            $warning = "This dashboard has no columns defined yet. Please add some entries to <code>dashboard_columns</code>.";
        }
    }

    if ($warning) {
        $context['banner_title'] = 'Dashboard Error';
        $context['include_settings_modal'] = true;
        $context['include_auto_refresh'] = false;
        $context['include_tools'] = false;
        view('layout_header_new.php', $context);
        echo "<p class='warning-box'>{$warning}</p>";
        view('layout_footer.php');
        return;
    }

    // === Resolve required context inputs for this dashboard
    $cohort_template_sql = $structure['_cohort'] ?? '';
    $required_inputs = extractRequiredInputsFromSQL($cohort_template_sql);

    $resolved_values = [];
    $resolved_types  = [];
    $missing_inputs  = [];

    if (!empty($required_inputs)) {
        try {
            $resolved = resolveClientContextSQLite($client, $required_inputs);
            $resolved_values = $resolved['values'] ?? [];
            $resolved_types  = $resolved['types'] ?? [];
            $missing_inputs  = $resolved['missing'] ?? [];
        } catch (Throwable $e) {
            $missing_inputs = $required_inputs; // treat as missing to show settings
            error_log("Context resolution error: " . $e->getMessage());
        }
    }

    if (!empty($missing_inputs)) {
        $context['banner_title'] = 'Dashboard Inputs Required';
        $context['include_settings_modal'] = true;
        $context['include_auto_refresh'] = false;
        $context['include_tools'] = false;
        view('layout_header_new.php', $context);
        echo "<p class='warning-box'>This dashboard needs additional inputs: <code>" . htmlspecialchars(implode(', ', $missing_inputs)) . "</code>. Use the ⚙️ Settings to set them.</p>";
        view('layout_footer.php');
        return;
    }

    // Provide ward name in context if present in resolved inputs (for banner convenience)
    if (isset($resolved_values['ward_cd'])) {
        $context['ward_cd'] = (int)$resolved_values['ward_cd'];
        $context['ward_name'] = getWardNameFromWardCdSQLite((int)$resolved_values['ward_cd']);
    }

    // Pass required inputs and their resolved display values to the header
    $context['required_inputs'] = $required_inputs; // array of token names
    $context['context_inputs']  = [];

    if (!empty($required_inputs)) {
        $defs = getContextDefinitionsSQLite(); // indexed by name (lowercase)
        foreach ($required_inputs as $name) {
            $lname   = strtolower($name);
            $def     = $defs[$lname] ?? null;
            $label   = $def['label'] ?? $name;
            $value   = $resolved_values[$lname] ?? null;
            $display = $value;

            // For selects, map stored value → option label for friendlier display
            if ($def && ($def['type'] ?? '') === 'select' && $value !== null && $value !== '') {
                try {
                    foreach (getContextOptionsSQLite($lname, null, 500) as $o) {
                        if ((string)($o['value'] ?? '') === (string)$value) {
                            $display = (string)($o['label'] ?? $display);
                            break;
                        }
                    }
                } catch (Throwable $e) {
                    /* keep raw value if options fail */
                }
            }

            $context['context_inputs'][] = [
                'name'    => $name,
                'label'   => $label,
                'value'   => $value,
                'display' => (string)$display,
            ];
        }
    }

    perfEnd("load structure");

    // === Select patients
    // Build cohort SQL from template using resolved context inputs
    $cohort_query = getCohortSQLFromStructure($structure, $resolved_values, $resolved_types);
    $cohort = getMultipleRows($cohort_query);
    $encntr_ids = array_column($cohort, 'ENCNTR_ID');
    $ward_for_cache = isset($resolved_values['ward_cd']) ? (int)$resolved_values['ward_cd'] : null;
    [$segment_results, $debug_errors, $segment_timings] = resolve_all_segments($structure, $cohort_query, $ward_for_cache);

    // Add cohort warmup ms to context (rounded to 1 decimal)
    $context['cohort_warmup'] = round($segment_timings['_cohort_warmup'] ?? 0, 1);

    perfStart("Build rows for table");
    $rows = [];
    // TODO: The spinal dashboard was intermittently crashing here. 
    // The fix was to set $rows as an empty array here, but that just hides the problem, which was
    // that the row building was failing at  $rows[] = $row;
    // Error was 'Undefined variable $row', 
    // Therefore, the core issue must be that resolve_all_segments() was failing without an error.

    foreach ($cohort as $patient) {
        $encntr_id = $patient['ENCNTR_ID'];
        $row = [];
        foreach ($segment_results as $label => $segments) {
            $seg = $segments[$encntr_id] ?? ['value' => '', 'suffix' => '', 'style' => ''];
            $row[$label] = [
                'text' => trim(($seg['value'] ?? '') . ' ' . ($seg['suffix'] ?? '')),
                'style' => $seg['style'] ?? ''
            ];
        }
        $rows[] = $row;
    }

    perfEnd("Build rows for table");

    // Set extra context fields for header view
    $context['banner_title'] = $context['dashboard_name'] . (isset($context['ward_name']) && $context['ward_name'] ? (' - ' . $context['ward_name']) : '');
    $context['include_settings_modal'] = true;
    $context['include_auto_refresh'] = true;
    $context['debug_errors'] = $debug_errors;

    // echo "<pre>Dashboard context1: " . json_encode($context) . "</pre>";
    view('layout_header_new.php', $context);

    if (defined('develop_mode') && develop_mode && count($debug_errors) > 0) {
        echo '<div id="debugErrorContainer" class="debug-output-container" style="display:none;">';

        foreach ($debug_errors as $i => $err) {
            $label = $err['segment_label'] ?? $err['label'] ?? 'Unknown';
            $message = $err['error'] ?? $err['message'] ?? print_r($err, true);
            $blockId = "debugBlock_$i";
            $raw_dump = is_string($message) ? $message : print_r($message, true);
            $raw_dump_escaped = htmlspecialchars($raw_dump);

            echo '<div class="debug-block">';
            echo '<button class="toggle-debug-block" data-target="' . $blockId . '" data-label="⚠ ' . htmlspecialchars($label) . '">▶ ⚠ ' . htmlspecialchars($label) . '</button>';
            echo '<pre id="' . $blockId . '" class="debug-error-text" style="display:none;">' . $raw_dump_escaped . '</pre>';
            echo '</div>';
        }

        echo '</div>';
    }

    // Render the main table
    perfStart("render table");

    echo render_simple_table($rows, develop_mode, $segment_timings);
    view('layout_footer.php');

    perfEnd("render table");
}

/*
DASHBOARD STRUCTURE AND COLUMN LAYOUT  
*/


function getCohortSQLFromStructure(array $structure, array $contextValues = [], array $typesByName = []): string {
    $group_sql = $structure['_cohort'] ?? '';
    if (empty($group_sql)) {
        throw new RuntimeException("No group_sql found in dashboard structure");
    }
    // Delegate to the generic substituter from settings_context_sqlite.php
    return substituteContextInputs($group_sql, $contextValues, $typesByName);
}

function buildCohortCTE(array $cohort_rows): string {
    $cte_lines = array_map(function ($row) {
        $cols = [];
        foreach ($row as $col => $val) {
            $escaped = $val === null ? 'NULL' : "'" . str_replace("'", "''", (string)$val) . "'";
            $cols[] = "$escaped AS \"$col\"";
        }
        return 'SELECT ' . implode(', ', $cols) . ' FROM DUAL';
    }, $cohort_rows);
    return "WITH cohort AS (\n    " . implode("\n    UNION ALL\n    ", $cte_lines) . "\n)";
}

function compileSegmentQuery(string $label, array $def, string $cohort_cte, array $encntr_ids): ?string {
    // Legacy SQL
    if (isset($def['sql'])) {
        return $def['sql'];
    }

    // Modular SQL
    $value_expr = null;
    $dt_expr = null;

    if (!empty($def['sql_segment_id'])) {
        $segment_metadata = getSegmentExpressionsById((int)$def['sql_segment_id']);
        $value_expr = $segment_metadata['segment_value_expr'] ?? null;
        $dt_expr    = $segment_metadata['segment_dt_expr'] ?? null;
    }

    if (!$value_expr) return null;

    $value_expr = ensureWrappedExpression($value_expr);
    $dt_expr = (!$dt_expr || strtolower($dt_expr) === 'null') ? 'NULL' : ensureWrappedExpression($dt_expr);

    return $cohort_cte
        . "\nSELECT encntr_id, $value_expr AS segment_value, TO_CHAR($dt_expr, 'YYYY-MM-DD HH24:MI:SS') AS segment_dt_tm FROM cohort a";
}

function resolve_all_segments(array $structure, string $cohort_query, ?int $ward_cd): array {
    $debug_errors = [];
    $segment_results = [];
    $segment_timings = [];

    $conn = connectToOracle('dashboard');

    try {
        // Always fetch encounter IDs
        $cohort_result = getOracleRowsWithErrors(
            sql        : $cohort_query,
            conn       : $conn,
            timeout_ms : 10000
        );
        if ($cohort_result['error']) {
            $debug_errors[] = ['segment_label' => '_cohort', 'error' => $cohort_result['error']];
            return [[], $debug_errors, []];
        }
        $cohort_rows = $cohort_result['rows'];
        if (COHORT_FILTER) {
            $cohort_rows = array_map(fn($row) => [
                'ENCNTR_ID' => $row['ENCNTR_ID'],
                'PERSON_ID' => $row['PERSON_ID'],
            ], $cohort_rows);
        }
        $encntr_ids = array_column($cohort_rows, 'ENCNTR_ID');

        // Build CTE
        $cohort_cte = COHORT_QUERY_PASSTHROUGH
            ? "WITH cohort AS (\n    " . $cohort_query . "\n)"
            : buildCohortCTE($cohort_rows);

        // Warmup - runs the cohort query against meaningless data to ensure the Oracle query cache is primed
        $t0 = microtime(true);
        $warmup = getOracleRowsWithErrors(
            sql        : $cohort_cte . "\nSELECT COUNT(*) FROM cohort",
            conn       : $conn
        );
        if ($warmup['error']) {
            $debug_errors[] = ['segment_label' => '_cohort_warmup', 'error' => $warmup['error']];
        }
        $segment_timings['_cohort_warmup'] = (microtime(true) - $t0) * 1000;

        // Segments
        perfStart("segment resolution loop");
        foreach ($structure as $label => $def) {
            if (str_starts_with($label, '_')) continue;

            perfStart("segment:$label");
            $t0 = microtime(true);

            $sql = compileSegmentQuery($label, $def, $cohort_cte, $encntr_ids);
            if (!$sql) {
                $debug_errors[] = ['segment_label' => $label, 'error' => "No SQL defined"];
                $segment_results[$label] = [];
                perfEnd("segment:$label");
                $segment_timings[$label] = (microtime(true) - $t0) * 1000;
                continue;
            }

            error_log('resolve_all_segments:: Resolved sql: '. $sql);

            $result = getOracleRowsWithErrors(
                sql        : $sql,
                conn       : $conn,
                timeout_ms : 10000
            );
            if ($result['error']) {
                $isTimeout = str_contains($result['error'], 'timed out');
                $debug_errors[] = ['segment_label' => $label, 'error' => $result['error']];
                foreach ($encntr_ids as $eid) {
                    $segment_results[$label][$eid] = [
                        'value'  => defined('develop_mode') && develop_mode ? ($isTimeout ? 'timeout' : 'error') : '',
                        'dt'     => null,
                        'suffix' => '',
                        'style'  => $isTimeout ? 'timeout' : 'error'
                    ];
                }
                perfEnd("segment:$label");
                $segment_timings[$label] = (microtime(true) - $t0) * 1000;
                continue;
            }

            $raw_data = [];
            foreach ($result['rows'] as $r) {
                $raw_data[$r['ENCNTR_ID']] = [
                    'segment_value' => $r['SEGMENT_VALUE'] ?? '',
                    'segment_dt_tm' => $r['SEGMENT_DT_TM'] ?? null
                ];
            }

            if (!empty($def['formatter'])) {
            $dashboard_id = $def['dashboard_id'] ?? null;
            $formatted_cache_key = "formatted_" . (string)($ward_cd ?? 0) . "_{$label}_" . md5(json_encode($encntr_ids));
                
                // ENHANCED: Use enhanced formatter with dashboard context
                $formatted_data = applyFormatterEnhanced($raw_data, $def['formatter'], $label, $dashboard_id);
                
                if ($formatted_data['success']) {
                    $segment_results[$label] = $formatted_data['data'];
                } else {
                    $segment_results[$label] = $formatted_data['data'];
                    $debug_errors[] = [
                        'segment_label' => $label,
                        'error' => $formatted_data['formatted_error_string'] ?? '(No message)'
                    ];
                }
            } else {
                foreach ($raw_data as $eid => $data) {
                    $segment_results[$label][$eid] = [
                        'value'  => $data['segment_value'] ?? '',
                        'dt'     => $data['segment_dt_tm'] ?? null,
                        'suffix' => '',
                        'style'  => ''
                    ];
                }
            }

            perfEnd("segment:$label");
            $segment_timings[$label] = (microtime(true) - $t0) * 1000;
        }
        perfEnd("segment resolution loop");

        return [$segment_results, $debug_errors, $segment_timings];
    } finally {
        disconnect(null, $conn);
    }
}


/*
SEGMENT RESOLUTION FUNCTIONS
*/


// Multi-path function that will likely need cleaned up in future

function getSegmentValues(array $encntr_ids, string $query_body, string $label = ''): array {
    error_log("getSegmentValues running for [$label]");

    if (empty($encntr_ids)) return [];

    // Case 1: query_body is a segment ID
    if (is_numeric($query_body)) {
        $segment_info = getSegmentExpressionsById((int)$query_body);

        $value_expr = $segment_info['segment_value_expr'] ?? null;
        $dt_expr = $segment_info['segment_dt_expr'] ?? 'NULL';

        if (!$value_expr) {
            error_log("ERROR: sql_segment_id '$query_body' missing segment_value_expr");
            return [];
        }

        $value_expr = ensureWrappedExpression($value_expr);
        $dt_expr = (!$dt_expr || strtolower($dt_expr) === 'null') ? 'NULL' : ensureWrappedExpression($dt_expr);

        $encntr_list = implode(',', array_map('intval', $encntr_ids));
        $sql = <<<SQL
            WITH cohort AS (
                SELECT * FROM encounter WHERE encntr_id IN ($encntr_list)
            )
            SELECT
                a.encntr_id,
                $value_expr AS segment_value,
                $dt_expr AS segment_dt_tm
            FROM cohort a
        SQL;

        error_log("Built dynamic SQL for sql_segment_id '$query_body':\n$sql");
    }

    // Case 2: query_body is raw SQL
    else {
        $sql = $query_body;
    }

    // Execute
    $rows = getMultipleRows($sql);
    if (!is_array($rows)) {
        error_log("ERROR: Segment [$label] failed or returned no results");
        return [];
    }

    // Map result
    $result = [];
    foreach ($rows as $row) {
        $result[$row['ENCNTR_ID']] = [
            'value' => $row['SEGMENT_VALUE'] ?? '',
            'dt' => $row['SEGMENT_DT_TM'] ?? null,
            'suffix' => $row['SEGMENT_SUFFIX'] ?? '',
            'style' => $row['SEGMENT_STYLE'] ?? '',
        ];
    }

    return $result;
}



/*
FORMATTERS
*/

function buildFormatterCTE(array $segment_data): string {
    $all_dt_null = true;

    $lines = array_map(function ($encntr_id, $data) use (&$all_dt_null) {
        $val = $data['segment_value'] === null
            ? 'NULL'
            : "'" . str_replace("'", "''", $data['segment_value']) . "'";

        $raw_dt = $data['segment_dt_tm'];

        // Warn if Oracle DATE is missing time component
        if (is_string($raw_dt) && preg_match('/^\d{2}-[A-Z]{3}-\d{2}$/i', $raw_dt)) {
            error_log("[buildFormatterCTE] WARNING: Truncated Oracle DATE without time: '$raw_dt' (encntr_id: $encntr_id)");
        }

        if ($raw_dt === null) {
            $dt = 'CAST(NULL AS DATE)';
        } else {
            $all_dt_null = false;
            $dt_obj = date_create($raw_dt);
            $dt_str = $dt_obj ? $dt_obj->format('Y-m-d H:i:s') : null;
            $dt = $dt_str
                ? "TO_DATE('$dt_str', 'YYYY-MM-DD HH24:MI:SS')"
                : 'CAST(NULL AS DATE)';
        }

        return "SELECT $encntr_id AS encntr_id, $val AS segment_value, $dt AS segment_dt_tm FROM DUAL";
    }, array_keys($segment_data), $segment_data);

    if ($all_dt_null) {
        error_log("[buildFormatterCTE] WARNING: All segment_dt_tm values are null — formatter may expect DATE");
    }

    return "WITH raw_data AS (\n    " . implode("\n    UNION ALL\n    ", $lines) . "\n)";
}

// Generate formatter SQL - uses ONLY sql_segments for placeholders

function generateFormatterSQL(array $exprs, ?int $dashboard_id = null): string {
    $select_parts = ["a.encntr_id"];
    $has_output = false;

    $map = [
        'segment_text_expr'   => 'segment_text',
        'segment_style_expr'  => 'segment_style',
        'segment_suffix_expr' => 'segment_suffix',
    ];

    foreach ($map as $key => $alias) {
        if (!empty($exprs[$key])) {
            $has_output = true;
            $expr = trim($exprs[$key]);
            $expr = rtrim($expr, ";\n\r\t ");
            
            // IMPORTANT: Use processFormatterPlaceholders which ONLY uses sql_segments
            $processed_expr = processFormatterPlaceholders($expr);
            
            $select_parts[] = "$processed_expr AS $alias";
            
            error_log("FORMATTER SQL: $key: '$expr' -> '$processed_expr'");
        }
    }

    if (!$has_output) {
        error_log("HAS_OUTPUT IS EMPTY!");
        return "SELECT encntr_id, '' AS segment_text, '' AS segment_style, '' AS segment_suffix FROM raw_data";
    }

    $select_clause = implode(",\n       ", $select_parts);
    
    return <<<SQL
    SELECT $select_clause
    FROM raw_data
    LEFT JOIN cohort a ON raw_data.encntr_id = a.encntr_id
    SQL;
}




// 'Fixed' version that properly routes to generateFormatterSQL (from Claude - do we actually need this?)

function generateFormatterSQLFixed(array $row, ?int $dashboard_id = null): string {
    $exprs = [
        'segment_text_expr'   => $row['segment_text_expr'] ?? '',
        'segment_style_expr'  => $row['segment_style_expr'] ?? '',
        'segment_suffix_expr' => $row['segment_suffix_expr'] ?? '',
    ];
    
    // Filter out empty expressions
    $exprs = array_filter($exprs, fn($expr) => !empty(trim($expr)));
    
    if (empty($exprs)) {
        return '';
    }
    
    // Use generateFormatterSQL which only uses sql_segments
    return generateFormatterSQL($exprs, $dashboard_id);
}


/**
 * Build enhanced CTE that includes cohort table for lateral joins
 * 
 * @param array $segment_data - Segment data with encounter IDs
 * @return string - Enhanced CTE SQL
 */
function buildEnhancedFormatterCTE(array $segment_data): string {
    $all_dt_null = true;

    // Build raw_data CTE
    $raw_data_lines = array_map(function ($encntr_id, $data) use (&$all_dt_null) {
        $val = $data['segment_value'] === null
            ? 'NULL'
            : "'" . str_replace("'", "''", $data['segment_value']) . "'";

        $raw_dt = $data['segment_dt_tm'];

        if ($raw_dt === null) {
            $dt = 'CAST(NULL AS DATE)';
        } else {
            $all_dt_null = false;
            $dt_obj = date_create($raw_dt);
            $dt_str = $dt_obj ? $dt_obj->format('Y-m-d H:i:s') : null;
            $dt = $dt_str
                ? "TO_DATE('$dt_str', 'YYYY-MM-DD HH24:MI:SS')"
                : 'CAST(NULL AS DATE)';
        }

        return "SELECT $encntr_id AS encntr_id, $val AS segment_value, $dt AS segment_dt_tm FROM DUAL";
    }, array_keys($segment_data), $segment_data);

    // Build cohort CTE with explicit column selection to avoid ambiguity
    $encntr_ids = array_keys($segment_data);
    $encntr_list = implode(',', array_map('intval', $encntr_ids));

    $raw_data_union = implode("\n    UNION ALL\n    ", $raw_data_lines);

    // Select specific columns and alias them clearly
    return <<<SQL
WITH raw_data AS (
    $raw_data_union
),
cohort AS (
    SELECT 
        e.encntr_id,
        e.person_id,
        e.loc_nurse_unit_cd,
        e.encntr_type_cd,
        e.admit_type_cd,
        e.reg_dt_tm,
        e.disch_dt_tm,
        p.birth_dt_tm,
        p.sex_cd,
        p.name_full_formatted
    FROM encounter e
    JOIN person p ON e.person_id = p.person_id
    WHERE e.encntr_id IN ($encntr_list)
)
SQL;
}



function applyFormatter(array $segment_data, string $formatter_sql, string $label = ''): array {
    perfStart($label);

    if (empty($segment_data)) {
        return failFormatter($label, "Formatter was invoked on an empty segment — this is a logic error.", []);
    }

    if (preg_match('/;\\s*$/', $formatter_sql)) {
        return failFormatter($label, "Formatter SQL ends with a semicolon — this is not allowed.", $segment_data, "Remove trailing semicolons from SQL fragments.");
    }

    try {

        $cte = buildFormatterCTE($segment_data);
        $full_sql = $cte . "\n" . $formatter_sql;

        error_log("[$label] Executing formatter SQL:");
        error_log($full_sql);

        $rows = getMultipleRowsWithDebug($full_sql, [], "formatter:$label");

        if (!is_array($rows) || count($rows) === 0) {
            if (!empty($GLOBALS['oracle_query_error'])) {
                throw new RuntimeException($GLOBALS['oracle_query_error']);
            }
            throw new RuntimeException("Formatter returned no rows.");
        }

        $result = [];

        foreach ($rows as $row) {
            $id = $row['ENCNTR_ID'];
            $original = $segment_data[$id] ?? ['segment_value' => '', 'segment_dt_tm' => null];

            $original_value = trim((string)($original['segment_value'] ?? ''));
            $original_dt    = trim((string)($original['segment_dt_tm'] ?? ''));

            $normalize = function ($raw, $fallback = '') {
                $trimmed = trim((string)($raw ?? ''));
                $lower = strtolower($trimmed);
                return match ($lower) {
                    '[null]'  => null,
                    '[blank]' => '',
                    default   => $trimmed !== '' ? $trimmed : $fallback,
                };
            };
            
            $text   = $normalize($row['SEGMENT_TEXT']   ?? null, $original_value);
            $suffix = $normalize($row['SEGMENT_SUFFIX'] ?? null, '');
            $style  = $normalize($row['SEGMENT_STYLE']  ?? null, '');

            $fmt_value = trim((string)($row['SEGMENT_VALUE'] ?? ''));
            $fmt_dt    = trim((string)($row['SEGMENT_DT_TM'] ?? ''));

            if ($fmt_value !== '' && $fmt_value !== $original_value) {
                error_log("Formatter '$label': SEGMENT_VALUE changed — ignored");
            }
            if ($fmt_dt !== '' && $fmt_dt !== $original_dt) {
                error_log("Formatter '$label': SEGMENT_DT_TM changed — ignored");
            }

            $result[$id] = [
                'value'  => $text,
                'dt'     => $original_dt,
                'suffix' => $suffix,
                'style'  => $style
            ];
        }

        perfEnd($label);
        return [
            'success' => true,
            'data' => $result,
            'error' => null,
            'formatted_error_string' => ''
        ];

    } catch (Throwable $e) {
        perfEnd($label);
        $cte = buildFormatterCTE($segment_data);
        $full_sql = $cte . "\n" . $formatter_sql;
        return buildFormatterErrorResponse($e, $label, $full_sql, $segment_data);
    }
}

function buildFormatterErrorArray(string $label, array $formatted_data): array {
    return [
        'label' => $label,
        'error' => $formatted_data['formatted_error_string'] ?? 'Unknown error',
        'message' => $formatted_data['formatted_error_string'] ?? '',
        'data' => $formatted_data['data'] ?? [],
    ];
}

function buildFormatterErrorResponse(Throwable $e, string $label, string $sql, array $segment_data): array {
    $error_msg = trim($e->getMessage());
    $lines = explode("\n", $sql);
    $highlight_index = null;

    // Try to extract an invalid identifier
    if (preg_match('/"([^"]+)": invalid identifier/i', $error_msg, $matches)) {
        $invalid_ident = strtolower($matches[1]);
        foreach ($lines as $i => $line) {
            if (stripos($line, $invalid_ident) !== false) {
                $highlight_index = $i;
                break;
            }
        }
    }

    // Fallback: if "FROM" appears near the error
    if ($highlight_index === null) {
        foreach (array_reverse($lines, true) as $i => $line) {
            if (stripos($line, 'from') !== false || stripos($line, 'select') !== false) {
                $highlight_index = $i;
                break;
            }
        }
    }

    // Final fallback
    $highlight_index ??= max(0, count($lines) - 5);

    // Extract context
    $context_lines = array_slice($lines, max(0, $highlight_index - 2), 5, true);
    $context_render = '';
    foreach ($context_lines as $i => $line) {
        $marker = ($i === $highlight_index) ? '>> ' : '   ';
        $context_render .= $marker . $line . "\n";
    }

    // Sample segment data
    $sample_data = array_slice($segment_data, 0, 3, true);
    $sample_render = print_r($sample_data, true);

    $formatted_error = "⚠ $label: Oracle error: $error_msg\n";
    if (str_contains($error_msg, 'https://docs.oracle.com')) {
        // If Oracle added a doc link, remove it
        $formatted_error = preg_replace('/https:\/\/docs\.oracle\.com[^\s]*/', '', $formatted_error);
    }

    $formatted_error .= "\n⮕ Context around error:\n$context_render";
    $formatted_error .= "\n⮕ Full SQL:\n$sql";
    $formatted_error .= "\n\n⮕ Sample data:\n$sample_render";

    return [
        'success' => false,
        'data' => array_map(fn($row) => [
            'value' => $row['segment_value'] ?? '',
            'dt'    => $row['segment_dt_tm'] ?? null,
            'suffix'=> '',
            'style' => ''
        ], $segment_data),
        'error' => $error_msg,
        'formatted_error_string' => $formatted_error
    ];
}

// Currently unused but could be helpful to migrate to the SQL segment editor?
function extractErrorContext(string $sql, string $error_msg): string {
    $lines = explode("\n", $sql);
    $snippet = [];
    $match_line = -1;

    // Try to extract an error token — e.g., a column or keyword
    preg_match('/ORA-\d{3,5}:\s+(?:ORA-\d{3,5}:)?\s*(.*?)\s+(?:found|encountered|expected)/i', $error_msg, $matches);
    $error_token = strtolower(trim($matches[1] ?? ''));

    error_log("[extractErrorContext] Extracted token: '$error_token' from: $error_msg");

    // Scan from bottom-up to catch late errors
    for ($i = count($lines) - 1; $i >= 0; $i--) {
        if ($error_token && stripos($lines[$i], $error_token) !== false) {
            $match_line = $i;
            break;
        }
    }

    // Fallback to 'SELECT' or 'FROM' from bottom-up
    if ($match_line === -1) {
        for ($i = count($lines) - 1; $i >= 0; $i--) {
            if (stripos($lines[$i], 'FROM') !== false || stripos($lines[$i], 'SELECT') !== false) {
                $match_line = $i;
                break;
            }
        }
    }

    // Final fallback — last 5 lines
    if ($match_line === -1) {
        $match_line = max(0, count($lines) - 5);
    }

    $start = max(0, $match_line - 2);
    $end = min(count($lines), $match_line + 3);

    for ($j = $start; $j < $end; $j++) {
        $prefix = $j === $match_line ? '>> ' : '   ';
        $snippet[] = $prefix . $lines[$j];
    }

    $context_block = implode("\n", $snippet);
    error_log("[extractErrorContext] Final context:\n$context_block");

    return $context_block;
}

function failFormatter(string $label, string $reason, array $segment_data = [], string $suggestion = ''): array {
    $lines = [];
    $lines[] = "⚠ $label: $reason";
    if ($suggestion !== '') {
        $lines[] = "⮕ Suggestion: $suggestion";
    }

    $message = implode("\n", $lines);
    error_log("[Formatter:$label] " . $reason);

    return [
        'success' => false,
        'data' => array_map(fn($row) => [
            'value'  => $row['segment_value'] ?? '',
            'dt'     => $row['segment_dt_tm'] ?? null,
            'suffix' => '',
            'style'  => ''
        ], $segment_data),
        'error' => $reason,
        'formatted_error_string' => $message
    ];
}


/*
HELPER FUNCTIONS
*/

/**
 * Render a simple HTML table from rows, with optional cell inspector.
 * NB if you later re-render the table via AJAX, call initSortableTables(document) or pass the container element
 */
function render_simple_table(array $rows, bool $develop_mode = false, array $segment_timings = []): string {

    // Early exit if completely empty input
    if (empty($rows)) return '<p>No data available for this ward or dashboard.</p>';

    // Add sortable-table class for client-side sorting
    $html = '<div class="table-container"><table class="sortable-table"><thead><tr>';

    // Header row with optional per-column timings, sortable
    $__colIndex = 0;
    foreach (array_keys($rows[0]) as $col) {
        $safe = htmlspecialchars($col, ENT_QUOTES);
        $label = str_replace('_', '<br>', $safe);

        $timing_html = '';
        if ($develop_mode && array_key_exists($col, $segment_timings)) {
            $ms = round((float)$segment_timings[$col], 1);
            $timing_html = '<span class="col-timing">(' . $ms . ' ms)</span>';
        }

        $th_attrs = ($develop_mode ? ' data-original-content="' . $safe . '"' : '')
                . ' data-col-index="' . $__colIndex . '" role="button" tabindex="0" aria-sort="none" style="cursor:pointer"';

        $html .= "<th$th_attrs>$label<span class=\"sort-indicator\"></span>$timing_html</th>";
        $__colIndex++;
    }
    $html .= '</tr></thead><tbody>';

    // Body rows
    foreach ($rows as $row) {
        $html .= '<tr>';
        foreach ($row as $key => $val) {
            if (is_array($val) && array_key_exists('text', $val)) {
                $text  = trim((string)$val['text']) === '' ? '&nbsp;' : (string)$val['text'];
                $raw   = trim((string)$val['text']) === '';
                $style = isset($val['style']) ? (string)$val['style'] : '';
                $attr  = $style !== '' ? ' class="' . htmlspecialchars($style, ENT_QUOTES) . '"' : '';

                // Escape HTML but allow <br>, and also turn \n into <br>
                $escaped = htmlspecialchars($text, ENT_QUOTES);
                $escaped = str_replace(['\\n', "\n"], '<br>', $escaped);

                $data_attr = $develop_mode ? ' data-original-content="' . htmlspecialchars(json_encode($val), ENT_QUOTES) . '"' : '';
                $html .= "<td$attr$data_attr>" . ($raw ? $text : $escaped) . "</td>";
            } else {
                // Escape HTML but allow <br>, and also turn \n into <br>
                $escaped_val = htmlspecialchars((string)$val, ENT_QUOTES);
                $escaped_val = str_replace(['\\n', "\n"], '<br>', $escaped_val);

                $data_attr = $develop_mode ? ' data-original-content="' . $escaped_val . '"' : '';
                $html .= "<td$data_attr>$escaped_val</td>";
            }
        }
        $html .= '</tr>';
    }
    $html .= '</tbody></table></div>';

    if ($develop_mode) {
        $html .= '<script src="js/cell-style-inspector.js?v=' . time() . '"></script>';
    }

    return $html;
}


/* 
CACHE HANDLING
NB See def at top of file define('CACHE_DIR', __DIR__ . '/cache'); 
*/

function get_cache(string $key) {
    if (defined('DISABLE_CACHE') && DISABLE_CACHE) {
        error_log("CACHE DISABLED: get_cache($key) returning false");
        return false;
    }

    $path = CACHE_DIR . '/' . md5($key) . '.cache';
    if (!file_exists($path)) return false;

    $data = file_get_contents($path);
    if ($data === false) return false;

    $payload = @unserialize($data);
    if (!is_array($payload) || !isset($payload['expires'], $payload['value'])) {
        error_log("Corrupt cache file: $path");
        return false;
    }

    if (time() > $payload['expires']) {
        unlink($path);
        error_log("Cache expired for key: $key");
        return false;
    }

    return $payload['value'];
}






function set_cache(string $key, $value, int $ttl = 300): void {
    if (defined('DISABLE_CACHE') && DISABLE_CACHE) {
        error_log("CACHE DISABLED: set_cache($key) skipped");
        return;
    }

    if (!is_dir(CACHE_DIR)) {
        mkdir(CACHE_DIR, 0777, true);
    }

    $path = CACHE_DIR . '/' . md5($key) . '.cache';
    $payload = [
        'expires' => time() + $ttl,
        'value' => $value
    ];
    file_put_contents($path, serialize($payload));
}

function delete_cache(string $key): void {
    $path = CACHE_DIR . '/' . md5($key) . '.cache';
    if (file_exists($path)) {
        unlink($path);
    }
}

function clear_all_cache(): void {
    if (!is_dir(CACHE_DIR)) return;
    foreach (glob(CACHE_DIR . '/*.cache') as $file) {
        unlink($file);
    }
}


// Tony/Claude code starts here

/**
 * Enhanced applyFormatter function that supports the new placeholder system
 * 
 * @param array $segment_data - Original segment data
 * @param string $formatter_sql - Formatter SQL with placeholders
 * @param string $label - Segment label for debugging
 * @param int $dashboard_id - Dashboard ID for caching
 * @return array - Formatted result
 */
function applyFormatterEnhanced(array $segment_data, string $formatter_sql, string $label = '', ?int $dashboard_id = null): array {
    perfStart($label);

    if (empty($segment_data)) {
        return failFormatter($label, "Formatter was invoked on an empty segment — this is a logic error.", []);
    }

    if (preg_match('/;\\s*$/', $formatter_sql)) {
        return failFormatter($label, "Formatter SQL ends with a semicolon — this is not allowed.", $segment_data, "Remove trailing semicolons from SQL fragments.");
    }

    try {
        // Build the enhanced CTE that includes the cohort data needed for lateral joins
        $enhanced_cte = buildEnhancedFormatterCTE($segment_data);
        $full_sql = $enhanced_cte . "\n" . $formatter_sql;

        error_log("[$label] Executing enhanced formatter SQL:");
        error_log($full_sql);

        $rows = getMultipleRowsWithDebug($full_sql, [], "formatter:$label");

        if (!is_array($rows) || count($rows) === 0) {
            if (!empty($GLOBALS['oracle_query_error'])) {
                throw new RuntimeException($GLOBALS['oracle_query_error']);
            }
            throw new RuntimeException("Formatter returned no rows.");
        }

        $result = [];

        foreach ($rows as $row) {
            $id = $row['ENCNTR_ID'];
            $original = $segment_data[$id] ?? ['segment_value' => '', 'segment_dt_tm' => null];

            $original_value = trim((string)($original['segment_value'] ?? ''));
            $original_dt    = trim((string)($original['segment_dt_tm'] ?? ''));

            $normalize = function ($raw, $fallback = '') {
                $trimmed = trim((string)($raw ?? ''));
                $lower = strtolower($trimmed);
                return match ($lower) {
                    '[null]'  => null,
                    '[blank]' => '',
                    default   => $trimmed !== '' ? $trimmed : $fallback,
                };
            };
            
            $text   = $normalize($row['SEGMENT_TEXT']   ?? null, $original_value);
            $suffix = $normalize($row['SEGMENT_SUFFIX'] ?? null, '');
            $style  = $normalize($row['SEGMENT_STYLE']  ?? null, '');

            $result[$id] = [
                'value'  => $text,
                'dt'     => $original_dt,
                'suffix' => $suffix,
                'style'  => $style
            ];
        }

        perfEnd($label);
        return [
            'success' => true,
            'data' => $result,
            'error' => null,
            'formatted_error_string' => ''
        ];

    } catch (Throwable $e) {
        perfEnd($label);
        $enhanced_cte = buildEnhancedFormatterCTE($segment_data);
        $full_sql = $enhanced_cte . "\n" . $formatter_sql;
        return buildFormatterErrorResponse($e, $label, $full_sql, $segment_data);
    }
}


/*
ENHANCED PLACEHOLDER SYSTEM FUNCTIONS
*/

/**
 * Extract placeholder names from expressions like [age], [bmi]
 * 
 * @param string $expression - SQL expression to scan
 * @return array - Array of unique placeholder names
 */
function extractSegmentPlaceholders(string $expression): array {
    preg_match_all('/\[([A-Za-z][A-Za-z0-9_ \-]*)\]/', $expression, $matches);
    return array_unique($matches[1]);
}

/**
 * Resolve placeholder names to their SQL segment information with caching
 * 
 * @param array $placeholders - Array of placeholder names
 * @param int|null $dashboard_id - Dashboard ID for cache scoping
 * @return array - Resolved segment information
 */
function resolveSegmentPlaceholders(array $placeholders, ?int $dashboard_id = null): array {
    $resolved = [];
    $cache_prefix = "segment_placeholder_" . ($dashboard_id ?? 'global');
    
    foreach ($placeholders as $placeholder) {
        $cache_key = $cache_prefix . "_" . $placeholder;
        
        // Check cache first
        $cached_result = get_cache($cache_key);
        if ($cached_result !== false) {
            error_log("Cache HIT for placeholder [$placeholder]");
            $resolved[$placeholder] = $cached_result;
            continue;
        }
        
        error_log("Cache MISS for placeholder [$placeholder] - resolving from database");
        
        // Resolve from sql_segments table by title
        $segment_info = getSegmentByTitle($placeholder);
        
        if ($segment_info) {
            // Process the segment expressions
            $processed_info = [
                'segment_id' => $segment_info['id'],
                'title' => $segment_info['title'],
                'value_expr' => $segment_info['segment_value_expr'],
                'dt_expr' => $segment_info['segment_dt_expr'] ?? null,
                'processed_value_expr' => null,
                'processed_dt_expr' => null
            ];
            
            // Apply placeholder processing to the expressions themselves
            if ($processed_info['value_expr']) {
                $processed_info['processed_value_expr'] = populate_placeholder(
                    $processed_info['value_expr'],
                    'lu_cerner_codes',
                    'parameter',
                    'codes',
                    '{',
                    '}'
                );
                $processed_info['processed_value_expr'] = ensureWrappedExpression($processed_info['processed_value_expr']);
            }
            
            if ($processed_info['dt_expr']) {
                $processed_info['processed_dt_expr'] = populate_placeholder(
                    $processed_info['dt_expr'],
                    'lu_cerner_codes',
                    'parameter',
                    'codes',
                    '{',
                    '}'
                );
                $processed_info['processed_dt_expr'] = ensureWrappedExpression($processed_info['processed_dt_expr']);
            }
            
            // Cache the resolved result (5 minute TTL)
            set_cache($cache_key, $processed_info, 300);
            
            $resolved[$placeholder] = $processed_info;
            
            error_log("Resolved placeholder [$placeholder] to segment ID {$segment_info['id']}");
        } else {
            error_log("WARNING: Could not resolve placeholder [$placeholder] - no matching segment found");
            
            // Cache the negative result for a shorter time (1 minute) to avoid repeated lookups
            set_cache($cache_key, null, 60);
            $resolved[$placeholder] = null;
        }
    }
    
    return array_filter($resolved); // Remove null entries
}

/**
 * Get SQL segment by title
 * 
 * @param string $title - Segment title to search for
 * @return array|null - Segment data or null if not found
 */
function getSegmentByTitle(string $title): ?array {
    $sql = "SELECT id, title, segment_value_expr, segment_dt_expr 
            FROM sql_segments 
            WHERE LOWER(title) = LOWER(:title) 
            LIMIT 1";
    
    $result = getMultipleRowsSQLite($sql, [':title' => $title]);
    
    return $result ? $result[0] : null;
}

/**
 * Replace placeholders in expression with actual SQL subqueries
 * 
 * @param string $expression - Original expression with placeholders
 * @param array $resolved_segments - Resolved segment information
 * @return string - Expression with placeholders replaced
 */
function replaceSegmentPlaceholdersInExpression(string $expression, array $resolved_segments): string {
    foreach ($resolved_segments as $placeholder => $segment_info) {
        if ($segment_info && $segment_info['processed_value_expr']) {
            // Replace [placeholder] with a reference to the lateral join alias
            $expression = str_replace(
                "[$placeholder]", 
                "{$placeholder}_value", 
                $expression
            );
        }
    }
    
    return $expression;
}


/**
 * Updated getDashboardStructure function that uses the corrected formatter SQL generation
 */
function getDashboardStructure(?int $dashboard_id = null): array {
    if ($dashboard_id === null) {
        throw new InvalidArgumentException("getDashboardStructure() requires a dashboard_id. None was provided.");
    }

    // Fetch core dashboard metadata with defensive quoting
    $meta_sql = <<<SQL
        SELECT 
            title, 
            "group_sql" AS group_sql
        FROM dashboards 
        WHERE id = :dashboard_id
    SQL;

    $meta_params = [':dashboard_id' => $dashboard_id];
    $meta_rows = getMultipleRowsSQLite($meta_sql, $meta_params);

    if (empty($meta_rows)) {
        throw new RuntimeException("Dashboard ID $dashboard_id not found.");
    }

    $meta = array_change_key_case($meta_rows[0], CASE_LOWER);

    if (empty($meta['group_sql'])) {
        throw new RuntimeException("Dashboard ID $dashboard_id is missing a group_sql definition.");
    }

    $structure = [
        '_name' => $meta['title'] ?? '[Untitled]',
        '_cohort' => trim($meta['group_sql']),
        '_ttl' => isset($meta['ttl']) && is_numeric($meta['ttl']) ? (int) $meta['ttl'] : 300,
    ];

    // Fetch column definitions
    $col_sql = "SELECT * FROM dashboard_columns WHERE dashboard_id = :dashboard_id AND include = 1 ORDER BY column_position";
    $columns = getMultipleRowsSQLite($col_sql, $meta_params);

    foreach ($columns as $row) {
        $row = array_change_key_case($row, CASE_LOWER);
        $title = $row['column_title'] ?? null;
        if (!$title) continue;

        $segment_def = [
            'refresh_rate' => isset($row['refresh_rate']) ? (int) $row['refresh_rate'] : 300,
            'cutoff' => is_numeric($row['cutoff'] ?? null) ? (int) $row['cutoff'] : null,
        ];

        if (!empty($row['sql_segment_id'])) {
            $segment_def['sql_segment_id'] = (int)$row['sql_segment_id'];
        }

        if (!empty($row['segment_value'])) {
            $segment_def['segment_value'] = $row['segment_value'];
        }

        if (!empty($row['segment_value_expr'])) {
            $segment_def['segment_value_expr'] = trim(rtrim($row['segment_value_expr'], ";\n\r\t "));
        }

        if (!empty($row['segment_dt'])) {
            $segment_def['segment_dt'] = $row['segment_dt'];
        } elseif (!empty($row['segment_dt_expr'])) {
            $segment_def['segment_dt_expr'] = trim(rtrim($row['segment_dt_expr'], ";\n\r\t "));
        }

        // $formatter_sql = generateFormatterSQLFixed($row, $dashboard_id);
        $formatter_sql = generateFormatterSQL($row);

        if ($formatter_sql) {
            $segment_def['formatter'] = $formatter_sql;
            $segment_def['dashboard_id'] = $dashboard_id;
        }

        $structure[$title] = $segment_def;
    }

    return $structure;
}


function processFormatterPlaceholders(string $expression): string {
    error_log("FORMATTER PLACEHOLDER: Input = '$expression'");
    
    // Replace placeholders ONLY from sql_segments table
    $expression = preg_replace_callback('/\[([A-Za-z][A-Za-z0-9_ \-]*)\]/', function($matches) {
        $placeholder = $matches[1];
        $full_placeholder = $matches[0]; // e.g., "[age]"
        
        error_log("FORMATTER PLACEHOLDER: Looking for segment '$placeholder'");
        
        try {
            // ONLY check sql_segments table
            $segment = getSegmentByTitle($placeholder);
            if ($segment && !empty($segment['segment_value_expr'])) {
                $replacement = $segment['segment_value_expr'];
                error_log("FORMATTER PLACEHOLDER: Found segment '$placeholder' = '$replacement'");
                
                // Process any nested Cerner code placeholders within the segment expression
                // (The segment expression itself may contain Cerner codes)
                $replacement = populate_placeholder(
                    $replacement,
                    'lu_cerner_codes',
                    'parameter',
                    'codes',
                    '{',
                    '}'
                );
                
                $final_replacement = ensureWrappedExpression($replacement);
                error_log("FORMATTER PLACEHOLDER: Final replacement for '$placeholder': $final_replacement");
                return $final_replacement;
            } else {
                error_log("FORMATTER PLACEHOLDER: No segment found for '$placeholder', leaving as-is");
                // Leave unchanged - it might be a column reference from the cohort
                // DO NOT process through lu_cerner_codes
                return $full_placeholder;
            }
        } catch (Exception $e) {
            error_log("FORMATTER PLACEHOLDER: Error looking up '$placeholder': " . $e->getMessage());
            return $full_placeholder;
        }
    }, $expression);
    
    error_log("FORMATTER PLACEHOLDER: Final result = '$expression'");
    
    // DO NOT process through lu_cerner_codes here
    // Formatter expressions should ONLY use sql_segments
    
    return $expression;
}

/**
 * Process placeholders for SEGMENT VALUE expressions using lu_cerner_codes
 * This is used for: segment_value_expr, segment_dt_expr
 * 
 * These expressions define the actual data queries and need Cerner codes
 */
function processSegmentValuePlaceholders(string $expression): string {
    error_log("SEGMENT VALUE PLACEHOLDER: Input = '$expression'");
    
    // ONLY use lu_cerner_codes for segment value and date expressions
    $expression = populate_placeholder(
        $expression,
        'lu_cerner_codes',
        'parameter',
        'codes',
        '{',
        '}'
    );
    
    error_log("SEGMENT VALUE PLACEHOLDER: After Cerner codes = '$expression'");
    return $expression;
}


/**
 * Fetch and prepare segment expressions - continues to use lu_cerner_codes
 * This is correct because segment_value_expr and segment_dt_expr need Cerner codes
 */
function getSegmentExpressionsById(int $segment_id): array {
    $columns = [
        'segment_value_expr' => 'segment_value_expr',
        'segment_dt_expr'    => 'segment_dt_expr'
    ];
    $results = [];

    foreach ($columns as $key => $column) {
        // 1) Retrieve the raw SQL expression from sqlite
        $expr = getScalarValueSQLite(
            "SELECT $column FROM sql_segments WHERE id = :id",
            [':id' => $segment_id]
        );

        // 2) Use lu_cerner_codes for segment value/date expressions
        // This is CORRECT - these expressions need Cerner codes
        $expr = populate_placeholder(
            $expr,
            'lu_cerner_codes',
            'parameter',
            'codes',
            '[',
            ']'
        );

        // 3) For the value expression, ensure it is present
        if ($column === 'segment_value_expr' && !$expr) {
            throw new RuntimeException(
                "No segment_value_expr found for sql_segment_id: $segment_id"
            );
        }

        // 4) Store into results
        $results[$key] = $expr !== '' ? $expr : null;
    }

    return [
        'segment_value_expr' => $results['segment_value_expr'],
        'segment_dt_expr'    => $results['segment_dt_expr']
    ];
}

/**
 * Test function to verify the separation
 */
function testPlaceholderSeparation(): void {
    echo "<h3>🧪 Placeholder Processing Separation Test</h3>";
    
    echo "<h4>1. Formatter Expressions (ONLY sql_segments):</h4>";
    $formatter_tests = [
        'Segment reference' => '[age]',
        'Multiple segments' => 'CASE WHEN [age] > 65 THEN [risk_score] END',
        'With Cerner placeholder' => '[creatinine]',  // This will NOT be resolved if not in sql_segments
    ];
    
    foreach ($formatter_tests as $desc => $expr) {
        echo "<p><strong>$desc:</strong><br>";
        echo "Input: <code>" . htmlspecialchars($expr) . "</code><br>";
        $result = processFormatterPlaceholders($expr);
        echo "Output: <code>" . htmlspecialchars($result) . "</code><br>";
        
        // Check what happened
        if ($result === $expr) {
            echo "<em>No change - placeholder not found in sql_segments</em>";
        } elseif (preg_match('/\[[A-Za-z][A-Za-z0-9_ \-]*\]/', $result)) {
            echo "<em>Some placeholders remain (not in sql_segments)</em>";
        } else {
            echo "<em>✅ All placeholders resolved from sql_segments</em>";
        }
        echo "</p>";
    }
    
    echo "<h4>2. Segment Value Expressions (ONLY lu_cerner_codes):</h4>";
    $segment_tests = [
        'Lab codes' => 'SELECT value FROM labs WHERE code IN ([creatinine])',
        'Admission types' => 'WHERE type IN ([emergency_admits])',
        'Segment reference' => '[age]',  // This will NOT be resolved in value expressions
    ];
    
    foreach ($segment_tests as $desc => $expr) {
        echo "<p><strong>$desc:</strong><br>";
        echo "Input: <code>" . htmlspecialchars($expr) . "</code><br>";
        $result = processSegmentValuePlaceholders($expr);
        echo "Output: <code>" . htmlspecialchars($result) . "</code><br>";
        
        if ($result === $expr) {
            echo "<em>No change - placeholder not found in lu_cerner_codes</em>";
        } else {
            echo "<em>✅ Placeholders resolved from lu_cerner_codes</em>";
        }
        echo "</p>";
    }
}

// Enable testing
if (isset($_GET['test_placeholder_separation'])) {
    testPlaceholderSeparation();
    exit;
}


/**
 * SIMPLE PLACEHOLDER TEST
 * 
 * Add this code temporarily to your psd.php file to test if placeholders are working
 * Add it right after the includes at the top of the file
 */

// Add this test code after your includes in psd.php
if (isset($_GET['test_placeholders'])) {
    echo "<h2>🧪 Placeholder System Test</h2>";
    
    // Test 1: Check if functions exist
    echo "<h3>Function Check:</h3>";
    $functions = ['getMultipleRowsSQLite', 'populate_placeholder', 'getSegmentByTitle'];
    foreach ($functions as $func) {
        echo ($func . ': ' . (function_exists($func) ? '✅' : '❌') . '<br>');
    }
    
    // Test 2: Check database connection
    echo "<h3>Database Check:</h3>";
    try {
        $tables = getMultipleRowsSQLite("SELECT name FROM sqlite_master WHERE type='table'");
        echo "SQLite connection: ✅<br>";
        echo "Tables found: " . count($tables) . "<br>";
        
        // Check specific tables
        $has_sql_segments = false;
        $has_lu_cerner_codes = false;
        foreach ($tables as $table) {
            if ($table['name'] === 'sql_segments') $has_sql_segments = true;
            if ($table['name'] === 'lu_cerner_codes') $has_lu_cerner_codes = true;
        }
        echo "sql_segments table: " . ($has_sql_segments ? '✅' : '❌') . "<br>";
        echo "lu_cerner_codes table: " . ($has_lu_cerner_codes ? '✅' : '❌') . "<br>";
        
    } catch (Exception $e) {
        echo "Database error: ❌ " . $e->getMessage() . "<br>";
    }
    
    // Test 3: Check sql_segments data
    if ($has_sql_segments) {
        echo "<h3>SQL Segments Data:</h3>";
        try {
            $count = getMultipleRowsSQLite("SELECT COUNT(*) as count FROM sql_segments");
            echo "Segments count: " . $count[0]['count'] . "<br>";
            
            $samples = getMultipleRowsSQLite("SELECT id, title FROM sql_segments LIMIT 3");
            echo "Sample segments:<br>";
            foreach ($samples as $segment) {
                echo "- ID: {$segment['id']}, Title: '{$segment['title']}'<br>";
            }
        } catch (Exception $e) {
            echo "Error reading sql_segments: " . $e->getMessage() . "<br>";
        }
    }
    
    // Test 4: Test placeholder replacement
    if ($has_lu_cerner_codes) {
        echo "<h3>Placeholder Replacement Test:</h3>";
        try {
            $test_expr = "[creatinine]";
            $result = populate_placeholder($test_expr, 'lu_cerner_codes', 'parameter', 'codes', '[', ']');
            echo "Input: '$test_expr'<br>";
            echo "Output: '$result'<br>";
            echo "Working: " . ($result !== $test_expr ? '✅' : '❌') . "<br>";
        } catch (Exception $e) {
            echo "Placeholder test error: " . $e->getMessage() . "<br>";
        }
    }
    
    // Test 5: Test generateFormatterSQL
    echo "<h3>Formatter SQL Test:</h3>";
    $test_exprs = [
        'segment_text_expr' => 'ROUND([creatinine], 1)',
        'segment_style_expr' => 'CASE WHEN [age] > 65 THEN "red" ELSE "green" END'
    ];
    
    try {
        $result = generateFormatterSQL($test_exprs, 1);
        echo "Generated SQL:<br><pre>" . htmlspecialchars($result) . "</pre>";
        
        // Check if placeholders were replaced
        if (strpos($result, '[creatinine]') !== false || strpos($result, '[age]') !== false) {
            echo "❌ Placeholders were NOT replaced in formatter SQL<br>";
        } else {
            echo "✅ Placeholders appear to have been replaced<br>";
        }
    } catch (Exception $e) {
        echo "Formatter test error: " . $e->getMessage() . "<br>";
    }
    
    echo "<hr><strong>Test Complete!</strong><br>";
    echo "Visit your page with ?test_placeholders to run this test<br>";
    exit;
}

/**
 * QUICK FIX FOR EXISTING SYSTEM
 * 
 * If the tests show that database connection is working but placeholders aren't being replaced,
 * try replacing your generateFormatterSQL function with this simpler version:
 */

function processAllPlaceholdersWorking(string $expression): string {
    error_log("PROCESSING CORRECTED: Input = '$expression'");
    
    // STEP 1: Replace segment placeholders from sql_segments table FIRST
    $expression = preg_replace_callback('/\[([A-Za-z][A-Za-z0-9_ \-]*)\]/', function($matches) {
        $placeholder = $matches[1];
        $full_placeholder = $matches[0]; // e.g., "[gender]"
        
        error_log("PROCESSING CORRECTED: Looking for segment '$placeholder'");
        
        try {
            $segment = getSegmentByTitle($placeholder);
            if ($segment && !empty($segment['segment_value_expr'])) {
                $replacement = $segment['segment_value_expr'];
                error_log("PROCESSING CORRECTED: Found segment '$placeholder' = '$replacement'");
                
                // Process any nested Cerner code placeholders in the replacement
                $replacement = populate_placeholder(
                    $replacement,
                    'lu_cerner_codes',
                    'parameter',
                    'codes',
                    '[',
                    ']'
                );
                
                // FIX: Make all column references in the gender segment unambiguous
                // The issue is both in the join and where clauses
                if (stripos($replacement, 'from code_value join person') !== false) {
                    // Fix the join condition to be explicit about table references
                    $replacement = preg_replace(
                        '/join\s+person\s+on\s+sex_cd\s*=\s*code_value/i',
                        'join person on person.sex_cd = code_value.code_value',
                        $replacement
                    );
                    // Also fix the WHERE clause to be unambiguous
                    $replacement = preg_replace(
                        '/where\s+person_id\s*=\s*a\.person_id/i',
                        'where person.person_id = a.person_id',
                        $replacement
                    );
                    error_log("PROCESSING CORRECTED: Fixed ambiguous join and where clause in gender segment");
                }
                
                $final_replacement = ensureWrappedExpression($replacement);
                error_log("PROCESSING CORRECTED: Final replacement for '$placeholder': $final_replacement");
                return $final_replacement;
            } else {
                error_log("PROCESSING CORRECTED: No segment found for '$placeholder', leaving for Cerner codes");
                // Return unchanged - let Cerner codes process it
                return $full_placeholder;
            }
        } catch (Exception $e) {
            error_log("PROCESSING CORRECTED: Error looking up '$placeholder': " . $e->getMessage());
            return $full_placeholder;
        }
    }, $expression);
    
    error_log("PROCESSING CORRECTED: After segment replacement = '$expression'");
    
    // STEP 2: Replace remaining Cerner code placeholders
    $expression = populate_placeholder(
        $expression,
        'lu_cerner_codes',
        'parameter',
        'codes',
        '[',
        ']'
    );
    error_log("PROCESSING CORRECTED: After Cerner codes = '$expression'");
    
    error_log("PROCESSING CORRECTED: Final result = '$expression'");
    return $expression;
}

/*
PLACEHOLDER CACHE MANAGEMENT FUNCTIONS
*/

/**
 * Clear placeholder cache for a dashboard
 * 
 * @param int $dashboard_id - Dashboard ID to clear cache for
 */
function clearPlaceholderCache(?int $dashboard_id = null): void {
    $cache_prefix = "segment_placeholder_" . ($dashboard_id ?? 'global');
    
    // Since we don't have a wildcard cache clear, we'll need to track what we've cached
    // For now, just clear all cache as a simple implementation
    clear_all_cache();
    
    error_log("Cleared placeholder cache for dashboard " . ($dashboard_id ?? 'global'));
}

/**
 * Validation function to check placeholder dependencies
 */
function validatePlaceholderDependencies($dashboard_id) {
    $issues = [];
    
    // Get all columns that use placeholders
    $sql = "SELECT id, column_title, segment_text_expr, segment_style_expr, segment_suffix_expr 
            FROM dashboard_columns 
            WHERE dashboard_id = :dashboard_id 
            AND (segment_text_expr LIKE '%[%]%' 
                 OR segment_style_expr LIKE '%[%]%' 
                 OR segment_suffix_expr LIKE '%[%]%')";
    
    $columns = getMultipleRowsSQLite($sql, [':dashboard_id' => $dashboard_id]);
    
    foreach ($columns as $column) {
        $all_placeholders = [];
        
        // Extract placeholders from all expression fields
        foreach (['segment_text_expr', 'segment_style_expr', 'segment_suffix_expr'] as $field) {
            if (!empty($column[$field])) {
                $placeholders = extractSegmentPlaceholders($column[$field]);
                $all_placeholders = array_merge($all_placeholders, $placeholders);
            }
        }
        
        // Check if each placeholder exists
        foreach (array_unique($all_placeholders) as $placeholder) {
            $segment = getSegmentByTitle($placeholder);
            if (!$segment) {
                $issues[] = [
                    'type' => 'missing_placeholder',
                    'column_id' => $column['id'],
                    'column_title' => $column['column_title'],
                    'placeholder' => $placeholder,
                    'message' => "Placeholder [{$placeholder}] not found in sql_segments table"
                ];
            }
        }
    }
    
    return $issues;
}

<?php
include_once 'dashboard_utils.php';
include_once 'general_utils.php';

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/dashboard.log');

// function build_dashboard_title($client): string {
//     $dashboard_type = getviasql("SELECT DASHBOARD_TYPE FROM PC_FUNCTION WHERE PC_NAME = :client", [':client' => $client]) ?: 'Unknown Dashboard';
//     $ward_required = $GLOBALS['ward_required'] ?? true;
//     $ward_name = $GLOBALS['ward_name'] ?? null;

//     $title = "Patient Safety Dashboard";
//     if ($dashboard_type !== 'Unknown Dashboard') {
//         $title .= " - $dashboard_type";
//     }
//     if ($ward_required && $ward_name) {
//         $title .= " - $ward_name";
//     }

//     $title .= " - $ward_name";
//     return $title;
// }

function render_sql_display($sql): string {
    return '<div style="background-color: #f8f9fa; padding: 10px; margin: 0px; border: 1px solid #dee2e6; border-radius: 4px;">
                <pre style="margin: 0; font-family: monospace;">' . htmlspecialchars($sql) . '</pre>
            </div>';
}

function render_table_headers(array $first_row): string {
    $output = '<thead><tr>';
    foreach (array_keys($first_row) as $header) {
        $parsed = parse_cell_modifiers($header, true);
        $style = $parsed['style'] . ' border: 1px solid #000 !important;';
        $class = isset($parsed['contains_html']) && $parsed['contains_html'] ? ' multiline' : '';
        $output .= '<th style="' . $style . '" class="' . trim($class) . '"';

        foreach ($parsed['data-attributes'] as $attr => $value) {
            $attr = htmlspecialchars($attr);
            $val = htmlspecialchars($value);
            $output .= $attr === 'onclick' ? " onclick=\"$val\"" : " data-$attr=\"$val\"";
        }

        $content = $parsed['contains_html'] ? $parsed['content'] : htmlspecialchars($parsed['content']);
        $output .= ">$content</th>";
    }
    return $output . '</tr></thead>';
}

function render_table_rows(array $rows): string {
    $output = '<tbody>';
    foreach ($rows as $row) {
        if (!is_array($row)) continue;
        $output .= '<tr>';
        foreach ($row as $cell) {
            $parsed = parse_cell_modifiers($cell);
            
            $style = $parsed['style'] . ' border: 1px solid #000 !important;';
            $classes = [];

            if (!empty($parsed['contains_html'])) $classes[] = 'multiline';
            if ($parsed['data-attributes']['center-tick'] ?? false) $classes[] = 'center-content';
            if ($parsed['data-attributes']['anon'] ?? false) {
                $classes[] = 'anon-hidden';
                $style = str_replace('background-color: #e8f5e8;', '', $style);
                $style .= ' background-color: #d3d3d3 !important; color: #666 !important; font-weight: bold !important;';
            }
            $content_trimmed = trim($parsed['content']);
            if (is_numeric($content_trimmed)) $classes[] = 'numeric';
            if (preg_match('/^\d{1,2}[\/\-]\d{1,2}[\/\-]\d{2,4}$/', $content_trimmed) ||
                preg_match('/^\d{4}[\/\-]\d{1,2}[\/\-]\d{1,2}$/', $content_trimmed)) {
                $classes[] = 'date';
            }
            if (strlen($content_trimmed) <= 10 && !strpos($content_trimmed, "\n") &&
                !isset($parsed['data-attributes']['spark'])) {
                $classes[] = 'compact';
            }

            $output .= '<td style="' . $style . '"';
            if ($classes) $output .= ' class="' . implode(' ', $classes) . '"';
            foreach ($parsed['data-attributes'] as $attr => $value) {
                $attr = htmlspecialchars($attr);
                $val = htmlspecialchars($value);
                $output .= $attr === 'onclick' ? " onclick=\"$val\"" : " data-$attr=\"$val\"";
            }
            $output .= '>';
            $output .= $parsed['contains_html'] ? $parsed['content'] : htmlspecialchars($parsed['content']);
            $output .= '</td>';
        }
        $output .= '</tr>';
    }
    return $output . '</tbody>';
}

function display_table($sql_json_decoded, $sql = null) {
    if (!is_array($sql_json_decoded) || empty($sql_json_decoded)) {
        return '<div class="error">Invalid or empty data</div>';
    }

    if (isset($sql_json_decoded['selector'])) return $sql_json_decoded['html'];
    if (isset($sql_json_decoded['error'])) return '<div class="error">' . htmlspecialchars($sql_json_decoded['error']) . '</div>';

    $output = '<div class="table-container">';
    if ($sql) $output .= render_sql_display($sql);

    $first_row = reset($sql_json_decoded);
    if (!is_array($first_row)) return '<div class="error">Invalid data structure</div>';

    $output .= '<table>';
    $output .= render_table_headers($first_row);
    $output .= render_table_rows($sql_json_decoded);
    $output .= '</table></div>';
    
    // Load JavaScript modules
    $output .= <<<HTML
    <script src="js/popup-chart.js?v=' . time() . '"></script>
    <script src="js/simple-inline-sparklines.js?v=' . time() . '"></script>
    <script src="js/render-table.js?v=' . time() . '"></script>   
HTML;

    return $output;
}



function expand_segment_placeholders(array $result, array $segment_sql_map): array {
    if (!isset($result['content']) || !is_string($result['content'])) {
        return $result;
    }

    $content = $result['content'];

    // Match all [segment] placeholders
    preg_match_all('/\[(\w+)\]/', $content, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $placeholder = $match[0];         // e.g. "[platelet]"
        $key = strtolower($match[1]);     // e.g. "platelet"

        if (isset($segment_sql_map[$key])) {
            $replacement = $segment_sql_map[$key];
            $content = str_replace($placeholder, $replacement, $content);
        }
    }

    $result['content'] = $content;
    return $result;
}
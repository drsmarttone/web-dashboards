<?php
include_once 'oracle_utils.php';
include_once 'SQL_utils.php';
include_once 'general_utils.php';



function remove_blank_lines($sql) {
    // Split into lines, trim each line, remove empty ones, and re-join
    $lines = explode("\n", $sql);
    $nonEmptyLines = array_filter(array_map('trim', $lines), fn($line) => $line !== '');
    return implode("\n", $nonEmptyLines);
}

function getClientJSON()
{
    // Track loading time
    $start_time = microtime(true);
    $_SESSION['sql_start_time'] = $start_time;

    // Add timestamp logging
    error_log("getClientJSON called at: " . date('Y-m-d H:i:s'));

    try {
        $client = getClientName();
        if (!$client) {
            throw new Exception('No client name found');
        }

        $client = str_replace('-', '_', $client);

        // Use secure functions with parameters
        $ward_cd = getClientLocationCode($client);
        $ward = getClientLocation($client);
        $dashboardType = getClientDashboardType($client);

        if (!$dashboardType) {
            throw new Exception('No dashboard type found for client: ' . $client);
        }

        $dashboardSQL = getDashboardSQL($dashboardType);

        if (!$dashboardSQL) {
            throw new Exception('No SQL query found for dashboard: ' . $dashboardType);
        }

        // Pre-process the SQL (this will log internally)
        error_log("Pre-processing SQL for dashboard: " . $dashboardType);
        $processedSQL = pre_process_sql($dashboardSQL);

        // Replace ward_cd placeholder
        $finalSQL = str_replace('[ward_cd]', "'" . $ward_cd . "'", $processedSQL);
        $finalSQL = remove_blank_lines($finalSQL);
        error_log("--------------------");
        error_log("Final SQL with ward_cd: " . $finalSQL);
        error_log("--------------------");
        
        // error_log("About to execute SQL: " . substr($finalSQL, 0, 200) . "..."); // Log first 200 chars of SQL
        $result = getJSONfromSQL($finalSQL);
        error_log("SQL executed, got result length: " . strlen($result)); // Log result length

        if ($result === null || $result === false) {
            throw new Exception('Failed to get valid JSON data from SQL');
        }
        $end_time = microtime(true);
        $execution_time = $end_time - $start_time;
        error_log("SQL execution completed in: " . $execution_time . " seconds");
        $_SESSION['dashboard_loaded'] = true;
        return $result;

    } catch (Exception $e) {

        return json_encode([
            'error' => $e->getMessage()
        ]);
    }
}


// function getClientName()
// {
//     $client_ip = $_SERVER['REMOTE_ADDR'] ?? '127.0.0.1';
//     $host = gethostbyaddr($client_ip);
//     $clientName = ($host !== $client_ip) ? explode('.', $host)[0] : $client_ip;

//     return str_replace('-', '_', $clientName); 
// }


function parse_cell_modifiers($cell_content, $is_header = false)
{

    // Can bypass for testing purposes

    // return [
    //     'content' => strstr($cell_content, '<', true),
    //     'style' => '', // 'padding: 8px; display: table-cell; min-height: 20px; min-width: 100px; vertical-align: middle; box-sizing: border-box; word-wrap: break-word;',
    //     'original' => '',
    //     'data-attributes' => [],
    //     'contains_html' => false
    // ];


    $result = [
        'content' => '',
        'style' => 'padding: 8px; display: table-cell; min-height: 20px; min-width: 100px; vertical-align: middle; box-sizing: border-box; word-wrap: break-word;',
        'original' => '',
        'data-attributes' => [],
        'contains_html' => false
    ];

    // Add header styling if this is a header cell
    if ($is_header) {
        $result['style'] .= ' background-color: #f0f0f0 !important; font-weight: bold; text-align: center !important;';
    }

    if (!is_string($cell_content)) {
        $result['content'] = (string) $cell_content;
        return $result;
    }

    $style = $result['style'];
    $parts = explode('<', $cell_content, 2);
    $mainContent = $parts[0];
    $modifiers = isset($parts[1]) ? $parts[1] : '';

    // Color mapping
    $colorMap = [
        'blue' => '#0000FF',
        'cyan' => '#00FFFF',
        'red' => '#FF0000',
        'green' => '#008000',
        'yellow' => '#FFFF00',
        'black' => '#000000',
        'white' => '#FFFFFF',
        'grey' => '#808080',
        'gray' => '#808080'
    ];

    // Extended color mapping for arrow symbols (Delphi-style colors)
    $extendedColorMap = [
        'clRed' => '#DC3545',
        'red' => '#DC3545',
        'clGreen' => '#28A745',
        'green' => '#28A745',
        'clBlue' => '#007BFF',
        'blue' => '#007BFF',
        'clYellow' => '#FFC107',
        'yellow' => '#FFC107',
        'clOrange' => '#FD7E14',
        'orange' => '#FD7E14',
        'clPurple' => '#6F42C1',
        'purple' => '#6F42C1',
        'clBlack' => '#000000',
        'black' => '#000000',
        'clWhite' => '#FFFFFF',
        'white' => '#FFFFFF',
        'clGray' => '#6C757D',
        'clGrey' => '#6C757D',
        'gray' => '#6C757D',
        'grey' => '#6C757D',
        'clDarkGreen' => '#155724',
        'darkgreen' => '#155724',
        'clDarkRed' => '#721C24',
        'darkred' => '#721C24',
        'clLightGreen' => '#D4EDDA',
        'lightgreen' => '#D4EDDA',
        'clLightRed' => '#F8D7DA',
        'lightred' => '#F8D7DA',
        'clNavy' => '#004085',
        'navy' => '#004085',
        'clMaroon' => '#721C24',
        'maroon' => '#721C24',
        'clTeal' => '#20C997',
        'teal' => '#20C997',
        'clSilver' => '#E9ECEF',
        'silver' => '#E9ECEF',
        'clPink' => '#E91E63',
        'pink' => '#E91E63',
        'clLime' => '#32CD32',
        'lime' => '#32CD32',
        'clAqua' => '#00FFFF',
        'aqua' => '#00FFFF',
        'clFuchsia' => '#FF00FF',
        'fuchsia' => '#FF00FF'
    ];

    // Merge color maps
    $allColors = array_merge($colorMap, $extendedColorMap);

    // Remove the opening </ and closing |/>
    $modifiers = preg_replace('/^\//', '', $modifiers);
    $modifiers = preg_replace('/\|\/>$/', '', $modifiers);

    // Debug logging
    error_log("DEBUG parse_cell_modifiers: Cell content: " . $cell_content);
    error_log("DEBUG parse_cell_modifiers: Main content: " . $mainContent);
    error_log("DEBUG parse_cell_modifiers: Modifiers: " . $modifiers);

    // Remove the opening </ and closing |/>
    $modifiers = preg_replace('/^\//', '', $modifiers);
    $modifiers = preg_replace('/\|\/>$/', '', $modifiers);

    // Flag to track if anon was processed
    $anon_processed = false;

    // Handle the simple case where there's just 'anon' without any other modifiers
    if (trim($modifiers) === 'anon') {
        error_log("DEBUG: Found simple anon modifier");
        $style .= ' cursor: pointer !important;';
        $result['data-attributes']['anon'] = 'true';
        $result['data-attributes']['anon-text'] = htmlspecialchars($mainContent);
        $result['data-attributes']['onclick'] = 'toggleAnonymousText(this)';
        $hiddenText = str_repeat('●', min(strlen($mainContent), 10));
        $result['content'] = $hiddenText;
        $anon_processed = true;
        error_log("DEBUG: Simple anon text hidden: " . $hiddenText);
    }

    // Parse all modifiers in format: modifier:value|modifier:value| OR just modifier|
    if (preg_match_all('/([^:|]+)(?::([^|]*))?\|?/', $modifiers, $matches, PREG_SET_ORDER)) {
        error_log("DEBUG parse_cell_modifiers: Found " . count($matches) . " modifiers");
        foreach ($matches as $match) {
            $modifierType = strtolower(trim($match[1]));
            $modifierValue = isset($match[2]) ? trim($match[2]) : '';

            error_log("DEBUG parse_cell_modifiers: Processing modifier: " . $modifierType . " with value: " . $modifierValue);

            switch ($modifierType) {
                case 'color':
                    // Handle background color
                    $color = strtolower($modifierValue);
                    if (strpos($color, 'cl') === 0) {
                        $color = substr($color, 2);
                    }
                    $finalColor = isset($colorMap[$color]) ? $colorMap[$color] : $color;
                    $style .= sprintf(' background-color: %s !important;', $finalColor);
                    $result['data-attributes']['color'] = htmlspecialchars($finalColor);
                    break;

                case 'fontcolor':
                    // Handle font color
                    $fontColor = strtolower($modifierValue);
                    if (strpos($fontColor, 'cl') === 0) {
                        $fontColor = substr($fontColor, 2);
                    }
                    $finalFontColor = isset($colorMap[$fontColor]) ? $colorMap[$fontColor] : $fontColor;
                    $style .= sprintf(' color: %s !important;', $finalFontColor);
                    $result['data-attributes']['fontcolor'] = htmlspecialchars($finalFontColor);
                    break;

                case 'fontsize':
                    // Handle font size
                    $fontSize = $modifierValue;
                    // Add 'px' if no unit is specified
                    if (is_numeric($fontSize)) {
                        $fontSize .= 'px';
                    }
                    $style .= sprintf(' font-size: %s !important;', $fontSize);
                    $result['data-attributes']['fontsize'] = htmlspecialchars($fontSize);
                    break;

                case 'alignment':
                    // Handle text alignment
                    $alignment = strtolower($modifierValue);
                    $alignment = ($alignment === 'centre') ? 'center' : $alignment;
                    if (in_array($alignment, ['left', 'center', 'right', 'justify'])) {
                        $style .= sprintf(' text-align: %s !important;', $alignment);
                        $result['data-attributes']['alignment'] = htmlspecialchars($alignment);
                    }
                    break;

                case 'highlightcolor':
                    // Handle highlight color (inner border that doesn't touch grid lines)
                    // Only apply highlight if cell has content
                    if (!empty(trim($mainContent))) {
                        $highlightColor = strtolower($modifierValue);
                        if (strpos($highlightColor, 'cl') === 0) {
                            $highlightColor = substr($highlightColor, 2);
                        }
                        $finalHighlightColor = isset($colorMap[$highlightColor]) ? $colorMap[$highlightColor] : $highlightColor;
                        // Use box-shadow to create an inner highlight with padding to avoid grid lines
                        $style .= sprintf(
                            ' box-shadow: inset 2px 2px 0 0 %s, inset -2px -2px 0 0 %s, inset 2px -2px 0 0 %s, inset -2px 2px 0 0 %s !important; padding: 6px 10px !important;',
                            $finalHighlightColor,
                            $finalHighlightColor,
                            $finalHighlightColor,
                            $finalHighlightColor
                        );
                        $result['data-attributes']['highlightcolor'] = htmlspecialchars($finalHighlightColor);
                    }
                    break;

                case 'fontstyle':
                    // Handle font style (bold, underline, italic)
                    $fontStyles = $modifierValue;

                    // Remove square brackets if present
                    $fontStyles = preg_replace('/^\[|\]$/', '', $fontStyles);

                    // Split by comma and process each style
                    $styles = explode(',', $fontStyles);
                    foreach ($styles as $styleOption) {
                        $styleOption = trim($styleOption);
                        switch (strtolower($styleOption)) {
                            case 'fsbold':
                                $style .= ' font-weight: bold !important;';
                                break;
                            case 'fsunderline':
                                $style .= ' text-decoration: underline !important;';
                                break;
                            case 'fsitalic':
                                $style .= ' font-style: italic !important;';
                                break;
                        }
                    }
                    $result['data-attributes']['fontstyle'] = htmlspecialchars($fontStyles);
                    break;

                case 'anon':
                    // Handle anonymous/hidden text
                    error_log("DEBUG: Processing anon modifier in switch");
                    $style .= ' cursor: pointer !important;';
                    $result['data-attributes']['anon'] = 'true';
                    $result['data-attributes']['anon-text'] = htmlspecialchars($mainContent);
                    $result['data-attributes']['onclick'] = 'toggleAnonymousText(this)';
                    // Hide the content initially
                    $hiddenText = str_repeat('●', min(strlen($mainContent), 10));
                    $result['content'] = $hiddenText;
                    $anon_processed = true;
                    error_log("DEBUG: Switch anon text hidden: " . $hiddenText);
                    break;

                case 'clickinfo':
                    // Handle clickable info
                    $style .= ' cursor: pointer !important;';
                    $result['data-attributes']['clickinfo'] = htmlspecialchars($modifierValue);
                    $result['data-attributes']['onclick'] = 'showClickInfo(this, event)';
                    break;

                case 'spark':
                    // Handle sparkline: spark:Weight,164848456,82.71,109.12
                    error_log("DEBUG: Processing spark modifier with value: " . $modifierValue);

                    // Parse the sparkline parameters
                    $sparkParams = explode(',', $modifierValue);
                    if (count($sparkParams) >= 4) {
                        $paramName = trim($sparkParams[0]);
                        $encntrId = trim($sparkParams[1]);
                        $yMin = floatval(trim($sparkParams[2]));
                        $yMax = floatval(trim($sparkParams[3]));

                        error_log("DEBUG: Spark params - Name: $paramName, Encounter: $encntrId, Y-min: $yMin, Y-max: $yMax");

                        // Add sparkline data attributes
                        $result['data-attributes']['spark'] = 'true';
                        $result['data-attributes']['spark-param'] = htmlspecialchars($paramName);
                        $result['data-attributes']['spark-encounter'] = htmlspecialchars($encntrId);
                        $result['data-attributes']['spark-ymin'] = $yMin;
                        $result['data-attributes']['spark-ymax'] = $yMax;

                        // Add a unique ID for this sparkline
                        $sparkId = 'spark_' . md5($encntrId . '_' . $paramName . '_' . time());
                        $result['data-attributes']['spark-id'] = $sparkId;

                        // Style the cell to accommodate sparkline
                        $style .= ' position: relative; padding-right: 80px !important; min-height: 40px !important;';

                        error_log("DEBUG: Sparkline configured with ID: $sparkId");
                    } else {
                        error_log("ERROR: Invalid spark modifier format. Expected: spark:ParamName,EncounterID,YMin,YMax");
                    }
                    break;

                case 'symbol':
                    // NEW: Handle symbol modifier within the regular modifier parsing
                    error_log("DEBUG: Processing symbol modifier with value: " . $modifierValue);

                    // For symbol, the value is just the arrow type (e.g., "Up_Arrow")
                    $symbol_type = $modifierValue;

                    // Look for symbolsize and symbolcolor in the remaining modifiers
                    $symbol_size = 16; // default
                    $symbol_color = '#000000'; // default

                    // Check for symbolsize and symbolcolor in all matches
                    foreach ($matches as $futureMatch) {
                        $futureModifierType = strtolower(trim($futureMatch[1]));
                        $futureModifierValue = isset($futureMatch[2]) ? trim($futureMatch[2]) : '';

                        if ($futureModifierType === 'symbolsize') {
                            $symbol_size = max(8, min(32, intval($futureModifierValue)));
                        } elseif ($futureModifierType === 'symbolcolor') {
                            $symbol_color = convert_color_name($futureModifierValue, $allColors);
                        }
                    }

                    $symbol_config = [
                        'size' => $symbol_size,
                        'color' => $symbol_color
                    ];

                    // Generate arrow HTML
                    $arrow_html = generate_arrow_symbol($symbol_type, $symbol_config);

                    // Add arrow to the main content
                    $mainContent .= $arrow_html;
                    $result['contains_html'] = true;

                    error_log("DEBUG: Symbol added. Type: $symbol_type, Size: $symbol_size, Color: $symbol_color");
                    break;

                case 'symbolsize':
                    // Handle symbol size (processed as part of symbol modifier)
                    error_log("DEBUG: Found symbolsize: " . $modifierValue);
                    break;

                case 'symbolcolor':
                    // Handle symbol color (processed as part of symbol modifier)
                    error_log("DEBUG: Found symbolcolor: " . $modifierValue);
                    break;
            }
        }
    }

    // Also handle alignment without the / | delimiters (for backward compatibility)
    if (preg_match('/alignment:(centre|left|right|center|justify)/i', $modifiers, $matches)) {
        $alignment = strtolower($matches[1]);
        $alignment = ($alignment === 'centre') ? 'center' : $alignment;
        $style .= sprintf(' text-align: %s !important;', $alignment);
        $result['data-attributes']['alignment'] = htmlspecialchars($alignment);
    }

    // Handle content processing
    $content = trim($mainContent);

    // Check if content contains line breaks and convert them to <br> tags
    if (strpos($content, "\n") !== false || strpos($content, "\r") !== false) {
        // Convert line breaks to <br> tags
        $content = nl2br($content);
        $result['contains_html'] = true;

        // Allow text wrapping for multi-line content
        $style .= ' white-space: normal !important; word-wrap: break-word !important;';

        error_log("DEBUG: Multi-line content detected and converted: " . $content);
    }

    // Handle underscores in column titles (split on new line) - only for headers
    if ($is_header && strpos($content, '_') !== false) {
        $content = str_replace('_', '<br>', $content);
        $result['contains_html'] = true;
        // Allow text wrapping for headers with underscores
        $style .= ' white-space: normal !important; word-wrap: break-word !important;';
    }

    // Convert TICK to tick symbol
    if (strtoupper($content) === 'TICK') {
        $content = '✓';  // Unicode check mark
        $style .= ' font-size: 24px; font-weight: bold; color: #008000; text-align: center;';
    }

    // Center any checkmark symbols (both ✓ and ✔)
    if ($content === '✓' || $content === '✔' || trim($content) === '✓' || trim($content) === '✔') {
        $style .= ' text-align: center !important;';
        $result['data-attributes']['center-tick'] = 'true';
    }

    // Only set content if anon wasn't processed (to avoid overriding the dots)
    if (!$anon_processed) {
        $result['content'] = $content;
    }

    $result['style'] = $style;
    $result['original'] = $cell_content;

    error_log("DEBUG: Final result content: " . $result['content']);
    error_log("DEBUG: Contains HTML: " . ($result['contains_html'] ? 'YES' : 'NO'));

    return $result;
}

// NEW: Helper function to parse symbol parameters
function parse_symbol_parameters($params_string, $color_map)
{
    $config = [
        'size' => 16,        // Default size
        'color' => '#000000'  // Default color (black)
    ];

    if (empty($params_string)) {
        return $config;
    }

    // Split by pipe to get individual parameters
    $params = explode('|', $params_string);

    foreach ($params as $param) {
        if (strpos($param, ':') !== false) {
            list($key, $value) = explode(':', $param, 2);

            switch (strtolower(trim($key))) {
                case 'symbolsize':
                    $config['size'] = max(8, min(32, intval($value))); // Clamp between 8-32px
                    break;

                case 'symbolcolor':
                    $config['color'] = convert_color_name($value, $color_map);
                    break;
            }
        }
    }

    return $config;
}

// NEW: Helper function to convert color names
function convert_color_name($color_name, $color_map)
{
    $color_name = trim($color_name);

    // Remove 'cl' prefix if present (for Delphi-style colors)
    $original_color = $color_name;
    if (strpos($color_name, 'cl') === 0) {
        $color_without_cl = substr($color_name, 2);
        error_log("DEBUG: Removed 'cl' prefix from '$color_name' -> '$color_without_cl'");

        // Try the version without 'cl' first
        if (isset($color_map[$color_without_cl])) {
            error_log("DEBUG: Found color without 'cl': $color_without_cl -> " . $color_map[$color_without_cl]);
            return $color_map[$color_without_cl];
        }
    }

    // Check if it's in our color map (with cl prefix)
    if (isset($color_map[$color_name])) {
        error_log("DEBUG: Found color with original name: $color_name -> " . $color_map[$color_name]);
        return $color_map[$color_name];
    }

    // Check if it's already a hex color
    if (preg_match('/^#[0-9A-Fa-f]{6}$/', $color_name)) {
        return $color_name;
    }

    // Check if it's a web color name
    $web_colors = ['red', 'green', 'blue', 'yellow', 'orange', 'purple', 'black', 'white', 'gray', 'grey', 'pink'];
    if (in_array(strtolower($color_name), $web_colors)) {
        return strtolower($color_name);
    }

    // Default to black if unrecognized
    error_log("WARNING: Unknown color '$original_color', defaulting to black");
    return '#000000';
}

// NEW: Helper function to generate arrow symbol HTML
function generate_arrow_symbol($symbol_type, $config)
{
    $size = $config['size'];
    $color = $config['color'];

    // Determine arrow direction and Unicode character
    $arrow_char = '';
    $arrow_class = '';

    switch (strtolower($symbol_type)) {
        case 'up_arrow':
        case 'uparrow':
        case 'up':
            $arrow_char = '▲'; // Solid up triangle
            $arrow_class = 'arrow-up';
            break;

        case 'down_arrow':
        case 'downarrow':
        case 'down':
            $arrow_char = '▼'; // Solid down triangle
            $arrow_class = 'arrow-down';
            break;

        case 'up_thin':
            $arrow_char = '↑'; // Thin up arrow
            $arrow_class = 'arrow-up-thin';
            break;

        case 'down_thin':
            $arrow_char = '↓'; // Thin down arrow
            $arrow_class = 'arrow-down-thin';
            break;

        case 'double_up':
            $arrow_char = '⬆'; // Double line up arrow
            $arrow_class = 'arrow-double-up';
            break;

        case 'double_down':
            $arrow_char = '⬇'; // Double line down arrow
            $arrow_class = 'arrow-double-down';
            break;

        default:
            $arrow_char = '●'; // Default to bullet point
            $arrow_class = 'arrow-default';
            error_log("WARNING: Unknown arrow type: $symbol_type");
            break;
    }

    // Generate HTML with inline styles for maximum compatibility
    $arrow_html = sprintf(
        '<span class="dashboard-arrow %s" style="color: %s; font-size: %dpx; font-weight: bold; display: inline-block; vertical-align: middle; margin: 0 2px;" title="Status indicator">%s</span>',
        htmlspecialchars($arrow_class),
        htmlspecialchars($color),
        $size,
        $arrow_char
    );

    error_log("DEBUG: Generated arrow HTML: " . $arrow_html);

    return $arrow_html;
}

// Handle POST: receive selected dashboard type
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST request received');
    $data = json_decode(file_get_contents('php://input'), true);

    $dashboard = $data['dashboard_type'] ?? null;
    $tclient = $data['client'] ?? null;

    if ($dashboard && $tclient) {
        error_log("Client '$tclient' selected dashboard '$dashboard'");
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Missing dashboard or client']);
    }
    exit;
}

// Handle POST: receive selected dashboard type
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST request received');
    $data = json_decode(file_get_contents('php://input'), true);

    $dashboard = $data['dashboard_type'] ?? null;
    $tclient = $data['client'] ?? null;

    if ($dashboard && $tclient) {
        error_log("Client '$tclient' selected dashboard '$dashboard'");
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Missing dashboard or client']);
    }
    exit;
}


// Handle POST: receive selected dashboard type
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    error_log('POST request received');
    $data = json_decode(file_get_contents('php://input'), true);

    $dashboard = $data['dashboard_type'] ?? null;
    $tclient = $data['client'] ?? null;

    if ($dashboard && $tclient) {
        error_log("Client '$tclient' selected dashboard '$dashboard'");
        header('Content-Type: application/json');
        echo json_encode(['status' => 'ok']);
    } else {
        http_response_code(400);
        echo json_encode(['error' => 'Missing dashboard or client']);
    }
    exit;
}

function getAvailableDashboards()
{
    $sql = "SELECT DASHBOARD FROM DASHBOARD_DEFS WHERE active = :active ORDER BY DASHBOARD";
    $params = [':active' => 1];
    return getMultipleRows($sql, $params);
}

function checkWardRequirement($dashboardType)
{
    $sql = "SELECT COUNT(*) FROM DASHBOARD_DEFS WHERE SQL LIKE '%[ward_cd]%' AND DASHBOARD = :dashboard_type";
    $params = [':dashboard_type' => $dashboardType];
    $count = getScalarValue($sql, $params);
    return ($count == 1);
}
?>
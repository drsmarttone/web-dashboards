<?php
include_once 'oracle_utils.php'; // Include the database connection file
#testing();
/*function testing()
{
    $result = replace_sql_placeholders('this is a test [age] and [dob] AND {SODIUM CODES} WITH {POTASSIUM CODES}');
    echo "<div id='overlay'>Result: $result</div>";
    $result = replace_sql_placeholders($result);
    echo "<div id='overlay'>Result2: $result</div>";
}*/

function pre_process_sql($sql)
{    
    // Remove single line comments (-- style)
    // Added \r?\n|$ to handle both end of line and end of file
    $sql = preg_replace('/--.*?(\r?\n|$)/m', '', $sql);

    // Remove multi-line comments (/* */ style) omitting to prevent removing the driving_site hints
//    $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);

    // Remove extra spaces
    $sql = preg_replace('/\s+/', ' ', $sql);

    // Remove leading and trailing spaces
    $sql = trim($sql);
    
    // Process complex clinical event patterns first (NEW)
    $sql = replace_clinical_event_patterns($sql);
    
    // Then process standard placeholders
    $sql = replace_sql_placeholders($sql);
    
    $processed_sql = $sql; // Replace with your actual processing
    
    return $processed_sql;
}

function replace_clinical_event_patterns($sql)
{
    // Pattern to match: [table:clinical_event|param:weight|id:encntr_id|itemtype:current|validate:numeric|]
    $pattern = '/\[table:clinical_event\|([^]]+)\]/';
    
    preg_match_all($pattern, $sql, $matches);
    
    foreach ($matches[0] as $index => $full_match) {
        $params_string = $matches[1][$index];
        
        // Parse the parameters
        $params = [];
        $param_pairs = explode('|', $params_string);
        
        foreach ($param_pairs as $pair) {
            if (trim($pair) === '') continue;
            $parts = explode(':', $pair, 2);
            if (count($parts) === 2) {
                $params[trim($parts[0])] = trim($parts[1]);
            }
        }
        
        // Generate the SQL subquery
        $subquery = generate_clinical_event_subquery($params);
        
        // Replace the pattern with the generated SQL
        $sql = str_replace($full_match, $subquery, $sql);
    }
    
    return $sql;
}

function generate_clinical_event_subquery($params)
{
    // Extract parameters with defaults
    $table = $params['table'] ?? 'clinical_event';
    $param_name = $params['param'] ?? '';
    $id_field = $params['id'] ?? 'encntr_id';
    $itemtype = $params['itemtype'] ?? 'current';
    $validate = isset($params['validate']) ? $params['validate'] : null;
    $retparam = $params['retparam'] ?? 'value';
    
    if (empty($param_name)) {
        return 'NULL'; // Invalid parameter
    }
    
    // Build the subquery
    $subquery = "(SELECT ";
    
    // Determine what to return
    if ($retparam === 'time') {
        // Convert GMT to London local time and return as DATE
        $subquery .= "CAST((FROM_TZ(CAST(ce.event_end_dt_tm AS TIMESTAMP), 'GMT') AT TIME ZONE 'Europe/London') AS DATE)";
    } else {
        // Return the result value
        $subquery .= "ce.result_val";
    }
    
    $subquery .= " FROM clinical_event ce ";
    
    // Use 'a.' as the standard alias for the outer query table
    $subquery .= "WHERE ce.{$id_field} = a.{$id_field} ";
    
    // Add parameter filtering using lu_test_codes
    $subquery .= "AND ce.event_cd IN (SELECT code FROM lu_test_codes WHERE UPPER(test) = UPPER('{$param_name}')) ";
    
    // Add validation if specified
    if ($validate === 'numeric') {
        $subquery .= "AND ce.result_val IS NOT NULL ";
        $subquery .= "AND validate_conversion(ce.result_val as number) = 1 ";
    } else {
        $subquery .= "AND ce.result_val IS NOT NULL ";
    }
    
    // Add ordering and row limiting based on itemtype
    switch (strtolower($itemtype)) {
        case 'current':
        case 'last':
            $subquery .= "ORDER BY ce.event_end_dt_tm DESC ";
            $subquery .= "FETCH FIRST 1 ROW ONLY";
            break;
            
        case 'first':
            $subquery .= "ORDER BY ce.event_end_dt_tm ASC ";
            $subquery .= "FETCH FIRST 1 ROW ONLY";
            break;
            
        case 'previous':
            $subquery .= "ORDER BY ce.event_end_dt_tm DESC ";
            $subquery .= "OFFSET 1 ROW FETCH NEXT 1 ROW ONLY";
            break;
            
        default:
            // Default to current/last
            $subquery .= "ORDER BY ce.event_end_dt_tm DESC ";
            $subquery .= "FETCH FIRST 1 ROW ONLY";
            break;
    }
    
    $subquery .= ")";
    
    return $subquery;
}

function load_segments($query, $open_char = '[', $close_char = ']', $titled = false)
{
    $raw = getJSONfromSQL($query);
    $segments = json_decode($raw, true);

    if (!$segments) {
        error_log("Failed to load segments for query: $query");
        return null; // ✅ exit cleanly
    }

    foreach ($segments as &$segment) {
        if (isset($segment['SEGMENT'])) {
            $segment_text = strtolower($segment['SEGMENT']);
            $segment['is_query'] = strpos($segment_text, '(select') !== false;
        }
    }
    unset($segment);

    return [$segments, $open_char, $close_char, $titled]; // ✅ no break here
}

function replace_sql_placeholders($sql)
{
    $sources = [
        // Each source is: [query, open_char, close_char, titled_flag, label]
        ["SELECT * FROM CERNER.SQL_SEGMENTS", '[', ']', true, 'CERNER.SQL_SEGMENTS'],
        ["SELECT TITLE, CODES FROM CERNER.CERNER_CODES", '{', '}', false, 'CERNER.CERNER_CODES'],
        ["SELECT TITLE, SEGMENT FROM DASHBOARD.SQL_SEGMENTS", '[', ']', false, 'DASHBOARD.SQL_SEGMENTS'],
        ["SELECT TITLE, SEGMENT FROM SQL_SEGMENTS", '[', ']', false, 'SQL_SEGMENTS'],
    ];

    foreach ($sources as [$query, $open_char, $close_char, $titled, $label]) {
        $raw = getJSONfromSQL($query);
        $segments = json_decode($raw, true);

        if (!$segments) {
            error_log("❌ Failed to decode segments from: $label");
            continue;
        }

        foreach ($segments as &$segment) {
            if (isset($segment['SEGMENT'])) {
                $segment_text = strtolower($segment['SEGMENT']);
                $segment['is_query'] = strpos($segment_text, '(select') !== false;
            }
        }
        unset($segment);

        error_log("✅ Loaded segments from $label:");
        error_log(print_r($segments, true));

        $sql = replace_sql_segments($sql, $segments, $open_char, $close_char, false, $titled);
    }

    error_log("🟢 Final processed SQL:\n" . $sql);
    return $sql;
}


// function replace_sql_placeholders($sql)
// {
//     // Replace placeholders with actual values
//     $lookupsql = "SELECT * FROM CERNER.SQL_SEGMENTS";
//     $lookup = getJSONfromSQL($lookupsql);
//     if (!$lookup || json_decode($lookup, true) === null) {
//         error_log("Failed to get SQL segments from CERNER.SQL_SEGMENTS");
//         return $sql; // Return original SQL if lookup fails
//     }
//     $sql = replace_sql_segments($sql, $lookup, '[', ']', false, true);

//     $lookupsql = "SELECT TITLE,CODES FROM CERNER.CERNER_CODES";
//     $lookup = getJSONfromSQL($lookupsql);
//     if (!$lookup || json_decode($lookup, true) === null) {
//         error_log("Failed to get codes from CERNER.CERNER_CODES");
//         return $sql;
//     }
//     $sql = replace_sql_segments($sql, $lookup, '{', '}', false, false);

//     $lookupsql = "SELECT TITLE,SEGMENT FROM DASHBOARD.SQL_SEGMENTS";
//     $lookup = getJSONfromSQL($lookupsql);
//     if (!$lookup || json_decode($lookup, true) === null) {
//         error_log("Failed to get segments from DASHBOARD.SQL_SEGMENTS");
//         return $sql;
//     }
//     $sql = replace_sql_segments($sql, $lookup, '[', ']', false,false);

//     $lookupsql = "SELECT TITLE,SEGMENT FROM SQL_SEGMENTS";
//     $lookup = getJSONfromSQL($lookupsql);
//     if (!$lookup || json_decode($lookup, true) === null) {
//         error_log("Failed to get segments from SQL_SEGMENTS");
//         return $sql;
//     }

//     $lookup = json_decode($lookup, true); // 🔥 THIS IS THE KEY LINE

//     foreach ($lookup as &$segment) {
//         $segment_text = strtolower($segment['SEGMENT']);
//         $segment['is_query'] = strpos($segment_text, '(select') !== false;
//     }
//     unset($segment); // break reference

//     $sql = replace_sql_segments($sql, $lookup, '[', ']', false,false);
//     error_log("Lookup segments: " . print_r($lookup, true));


//     error_log("Processed SQL: " . $sql);
//     // echo("Processed SQL: " . $sql);
//     return $sql;
// }


function tidy_sql($sql)
{
    // Keywords that should start on new lines
    $keywords = array(
        'SELECT',
        'FROM',
        'WHERE',
        'GROUP BY',
        'HAVING',
        'ORDER BY',
        'LEFT JOIN',
        'RIGHT JOIN',
        'INNER JOIN',
        'OUTER JOIN',
        'UNION',
        'VALUES',
        'SET',
        'WITH'
    );

    // First clean up extra whitespace
    $sql = preg_replace('/\s+/', ' ', trim($sql));

    // Add newlines before keywords
    foreach ($keywords as $keyword) {
        $sql = preg_replace('/\s+' . $keyword . '\s+/i', "\n" . $keyword . ' ', $sql);
    }

    // Add newlines and indentation for parentheses
    $lines = explode("\n", $sql);
    $result = '';
    $indent = 0;

    foreach ($lines as $line) {
        $line = trim($line);

        // Decrease indent if line starts with closing parenthesis
        if (strpos($line, ')') === 0) {
            $indent = max(0, $indent - 1);
        }

        // Add indentation
        $result .= str_repeat('    ', $indent) . $line . "\n";

        // Increase indent if line contains opening parenthesis
        $indent += substr_count($line, '(') - substr_count($line, ')');
        $indent = max(0, $indent);
    }

    return trim($result);
}

// function replace_sql_segments($sql, $json_segments, $open_char = '[', $close_char = ']', $case_sensitive = false, $titled = false)
// {
//     // Convert JSON string to array if needed
//     if (is_string($json_segments)) {
//         $segments = json_decode($json_segments, true);

//         // Check if json_decode failed or returned error message
//         if ($segments === null || (is_array($segments) && isset($segments['error']))) {
//             error_log("Failed to process JSON segments: " . $json_segments);
//             return $sql; // Return original SQL without replacements
//         }
//     } else {
//         $segments = $json_segments;
//     }

//     // Verify segments is an array
//     if (!is_array($segments)) {
//         error_log("Invalid segments data type: " . gettype($segments));
//         return $sql;
//     }
    
//     // Escape the open and close characters for regex
//     $open_char_escaped = preg_quote($open_char, '/');
//     $close_char_escaped = preg_quote($close_char, '/');

//     // Find all placeholders between specified characters
//     preg_match_all('/' . $open_char_escaped . '(.*?)' . $close_char_escaped . '/', $sql, $matches);

//     if (!empty($matches[1])) {
//         foreach ($matches[1] as $placeholder) {
//             foreach ($segments as $segment) {
//                 $keys = array_keys($segment);
//                 $first_col = $segment[$keys[0]];
//                 $second_col = $segment[$keys[1]];

//                 if ($case_sensitive) {
//                     $match = ($first_col === $placeholder);
//                 } else {
//                     $match = (strtolower($first_col) === strtolower($placeholder));
//                 }

//                 if ($match) {
//                     $replacement = $second_col;
//                     if ($titled) {
//                         $replacement .= ' ' . $placeholder ;
//                     }
//                     $sql = str_replace($open_char . $placeholder . $close_char, $replacement, $sql);
//                     break;
//                 }
//             }
//         }
//     }

//     return $sql;
// }


function replace_sql_segments($sql, $segments, $open_char = '[', $close_char = ']', $case_sensitive = false, $titled = false)
{
    if (!is_array($segments)) {
        error_log("replace_sql_segments: invalid segments data");
        return $sql;
    }

    $open_escaped = preg_quote($open_char, '/');
    $close_escaped = preg_quote($close_char, '/');

    preg_match_all('/' . $open_escaped . '(.*?)' . $close_escaped . '/', $sql, $matches);

    if (!empty($matches[1])) {
        foreach ($matches[1] as $placeholder) {
            foreach ($segments as $segment) {
                $keys = array_keys($segment);
                if (count($keys) < 2) {
                    continue;
                }

                $key = $segment[$keys[0]];
                $value = $segment[$keys[1]];

                $match = $case_sensitive
                    ? ($key === $placeholder)
                    : (strtolower($key) === strtolower($placeholder));

                if ($match) {
                    $replacement = trim($value);

                    if (!empty($segment['is_query'])) {
                        // Wrap subquery if needed and alias it
                        if (!str_starts_with($replacement, '(')) {
                            $replacement = '(' . $replacement . ')';
                        }
                        $replacement .= ' AS ' . $placeholder;
                    } elseif ($titled) {
                        $replacement .= ' ' . $placeholder;
                    }

                    $sql = str_replace($open_char . $placeholder . $close_char, $replacement, $sql);
                    break;
                }
            }
        }
    }

    return $sql;
}
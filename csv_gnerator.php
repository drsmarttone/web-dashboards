<?php
// csv_generator.php - Main CSV generation logic

function generateCSVFile($params)
{
    $template_id = $params['template_id'];
    $ward_cd = $params['ward_cd'];

    // Get template
    $template = getCSVTemplate($template_id);
    if (!$template) {
        return ['success' => false, 'error' => 'Template not found'];
    }

    // Get template columns
    $columns = getCSVColumns($template_id);
    if (empty($columns)) {
        return ['success' => false, 'error' => 'No columns defined'];
    }

    try {
        $start_time = microtime(true);

        // Generate cohort
        $cohort_sql = str_replace('[ward_cd]', $ward_cd, $template['group_sql']);
        $cohort_sql = str_replace('{{ward_cd}}', $ward_cd, $cohort_sql);

        $conn = connectToOracle('dashboard');
        $cohort_result = getOracleRowsWithErrors($cohort_sql, [], '_cohort', $conn);

        if ($cohort_result['error']) {
            return ['success' => false, 'error' => 'Cohort query failed: ' . $cohort_result['error']];
        }

        $cohort_rows = $cohort_result['rows'];
        $encntr_ids = array_column($cohort_rows, 'ENCNTR_ID');

        // Build CSV data
        $csv_data = [];
        $headers = array_column($columns, 'column_title');
        $csv_data[] = $headers;

        // Process each patient
        foreach ($cohort_rows as $patient) {
            $row = [];
            foreach ($columns as $column) {
                $segment_value = executeSegmentForPatient($patient, $column, $cohort_sql);
                $row[] = $segment_value;
            }
            $csv_data[] = $row;
        }

        // Generate CSV file
        $filename = generateCSVFilename($template['title'], $ward_cd);
        $filepath = saveCSVToFile($csv_data, $filename);

        $end_time = microtime(true);
        $duration = round(($end_time - $start_time) * 1000);

        // Update template last run
        updateTemplateLastRun($template_id, $duration);

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'record_count' => count($cohort_rows),
            'duration_ms' => $duration
        ];

    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

function executeSegmentForPatient($patient, $column, $cohort_sql)
{
    // Get segment details
    $segment = getSegmentById($column['sql_segment_id']);
    if (!$segment)
        return '';

    $value_expr = $segment['segment_value_expr'];
    $dt_expr = $segment['segment_dt_expr'] ?? 'NULL';

    if (!$value_expr)
        return '';

    // Build query using CTE structure like dashboard system
    $dt_expr_sql = ($dt_expr === 'NULL') ? 'NULL' : "TO_CHAR($dt_expr, 'YYYY-MM-DD HH24:MI:SS')";

    $sql = <<<SQL
    WITH cohort AS (
        $cohort_sql
    )
    SELECT 
        $value_expr AS segment_value,
        $dt_expr_sql AS segment_dt_tm
    FROM cohort a
    WHERE a.encntr_id = {$patient['ENCNTR_ID']}
    SQL;

    try {
        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($sql, [], '_segment', $conn);

        if ($result['error'] || empty($result['rows'])) {
            return '';
        }

        return $result['rows'][0]['SEGMENT_VALUE'] ?? '';

    } catch (Exception $e) {
        error_log("Segment execution error: " . $e->getMessage());
        return '';
    }
}

function saveCSVToFile($csv_data, $filename)
{
    $csv_dir = __DIR__ . '/generated_csv/';
    if (!is_dir($csv_dir)) {
        mkdir($csv_dir, 0755, true);
    }

    $filepath = $csv_dir . $filename;
    $handle = fopen($filepath, 'w');

    foreach ($csv_data as $row) {
        fputcsv($handle, $row);
    }

    fclose($handle);
    return $filepath;
}

function generateCSVFilename($template_title, $ward_cd)
{
    $safe_title = preg_replace('/[^a-z0-9]/i', '_', $template_title);
    $date = date('Y-m-d_H-i-s');
    return strtolower($safe_title) . "_ward_{$ward_cd}_{$date}.csv";
}
?>
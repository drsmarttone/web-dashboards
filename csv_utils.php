<?php
/**
 * Enhanced CSV Framework Utility Functions with League CSV
 * 
 * This version uses League\Csv for all CSV operations
 */

// Include required files
require_once 'sqlite_utils.php';
require_once 'oracle_utils.php';
require_once 'general_utils.php';

// CSV League classes
use League\Csv\Writer;
use League\Csv\Reader;
use League\Csv\Statement;
use League\Csv\CharsetConverter;

/**
 * Check if League CSV is available, if not provide fallback
 */
function checkLeagueCSV()
{
    if (!class_exists('League\Csv\Writer')) {
        throw new Exception('League CSV library is required. Install with: composer require league/csv');
    }
}

/**
 * CSV TEMPLATE OPERATIONS
 */

function getCSVTemplate($template_id)
{
    $sql = "SELECT * FROM csv_templates WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$template_id]);
    return $result ? $result[0] : null;
}

function getAllCSVTemplates($active_only = false)
{
    $sql = "SELECT * FROM csv_templates";
    $params = [];

    if ($active_only) {
        $sql .= " WHERE active = 1";
    }

    $sql .= " ORDER BY when_created DESC";

    return getMultipleRowsSQLite($sql, $params);
}

function createCSVTemplate($data)
{
    $sql = "INSERT INTO csv_templates (title, group_sql, created_by, active) VALUES (?, ?, ?, 1)";
    $params = [
        $data['title'],
        $data['group_sql'],
        $data['created_by'] ?? 'System'
    ];

    $result = executeSQLite($sql, $params);

    if ($result) {
        // Get the inserted ID
        $lastId = getScalarValueSQLite("SELECT last_insert_rowid()", []);
        return ['success' => true, 'template_id' => $lastId];
    }

    return ['success' => false, 'error' => 'Failed to create template'];
}

function updateCSVTemplate($template_id, $data)
{
    $sql = "UPDATE csv_templates SET title = ?, group_sql = ? WHERE id = ?";
    $params = [$data['title'], $data['group_sql'], $template_id];

    $result = executeSQLite($sql, $params);
    return ['success' => $result, 'message' => $result ? 'Template updated' : 'Update failed'];
}

function deleteCSVTemplate($template_id)
{
    try {
        // First delete associated columns
        $delete_columns_sql = "DELETE FROM csv_columns WHERE csv_template_id = ?";
        executeSQLite($delete_columns_sql, [$template_id]);

        // Then delete the template
        $delete_template_sql = "DELETE FROM csv_templates WHERE id = ?";
        $result = executeSQLite($delete_template_sql, [$template_id]);

        return ['success' => $result, 'message' => $result ? 'Template deleted' : 'Delete failed'];
    } catch (Exception $e) {
        return ['success' => false, 'error' => $e->getMessage()];
    }
}

/**
 * CSV COLUMN OPERATIONS
 */

function getCSVColumns($template_id)
{
    $sql = "
        SELECT 
            cc.*,
            ss.title as segment_title,
            ss.segment_value_expr,
            ss.segment_dt_expr,
            ss.status as segment_status,
            ss.execution_msec
        FROM csv_columns cc
        JOIN sql_segments ss ON cc.sql_segment_id = ss.id
        WHERE cc.csv_template_id = ? AND cc.include = 1
        ORDER BY cc.column_position
    ";

    return getMultipleRowsSQLite($sql, [$template_id]);
}

function addCSVColumn($template_id, $sql_segment_id, $column_title = null, $position = null)
{
    // Get segment details if column_title not provided
    if (!$column_title) {
        $segment = getSegmentById($sql_segment_id);
        $column_title = $segment ? $segment['title'] : 'Untitled Column';
    }

    // Get next position if not provided
    if (!$position) {
        $max_pos_sql = "SELECT COALESCE(MAX(column_position), 0) + 1 FROM csv_columns WHERE csv_template_id = ?";
        $position = getScalarValueSQLite($max_pos_sql, [$template_id]);
    }

    $sql = "INSERT INTO csv_columns (csv_template_id, column_position, sql_segment_id, column_title, include) VALUES (?, ?, ?, ?, 1)";
    $params = [$template_id, $position, $sql_segment_id, $column_title];

    $result = executeSQLite($sql, $params);
    return ['success' => $result, 'message' => $result ? 'Column added' : 'Failed to add column'];
}

/**
 * SQL SEGMENT OPERATIONS
 */

function getSegmentById($segment_id)
{
    $sql = "SELECT * FROM sql_segments WHERE id = ? LIMIT 1";
    $result = getMultipleRowsSQLite($sql, [$segment_id]);
    return $result ? $result[0] : null;
}

function getAvailableSegments($status_filter = null)
{
    $sql = "
        SELECT 
            id, 
            title, 
            status, 
            segment_value_expr, 
            segment_dt_expr, 
            execution_msec, 
            required_parameters,
            DESCRIPTION,
            created_by,
            when_created
        FROM sql_segments
    ";
    $params = [];

    if ($status_filter !== null) {
        $sql .= " WHERE status = ?";
        $params[] = $status_filter;
    }

    $sql .= " ORDER BY title";

    return getMultipleRowsSQLite($sql, $params);
}

function searchAvailableSegments($search_term = '', $status_filter = null, $options = [])
{
    $sql = "
        SELECT 
            id, 
            title, 
            status, 
            segment_value_expr, 
            segment_dt_expr, 
            execution_msec, 
            required_parameters,
            DESCRIPTION,
            created_by,
            when_created,
            -- Add relevance scoring for better search results
            CASE 
                WHEN LOWER(title) LIKE LOWER(?) THEN 4
                WHEN LOWER(title) LIKE LOWER(?) THEN 3
                WHEN LOWER(DESCRIPTION) LIKE LOWER(?) THEN 2
                WHEN LOWER(segment_value_expr) LIKE LOWER(?) THEN 1
                ELSE 0
            END as relevance_score
        FROM sql_segments
    ";

    $params = [];
    $where_conditions = [];

    // Add search condition if provided
    if (!empty($search_term)) {
        $exact_match = $search_term;
        $partial_match = '%' . $search_term . '%';

        // For relevance scoring
        $params = [$exact_match, $partial_match, $partial_match, $partial_match];

        $search_condition = "(
            LOWER(title) LIKE LOWER(?) 
            OR LOWER(segment_value_expr) LIKE LOWER(?) 
            OR LOWER(segment_dt_expr) LIKE LOWER(?)
            OR LOWER(DESCRIPTION) LIKE LOWER(?)
            OR LOWER(created_by) LIKE LOWER(?)
        )";
        $where_conditions[] = $search_condition;

        // Add search parameters
        $search_param = '%' . $search_term . '%';
        $params = array_merge($params, [$search_param, $search_param, $search_param, $search_param, $search_param]);
    } else {
        // No search term, so no relevance scoring needed
        $params = ['', '', '', ''];
    }

    // Add status filter if provided
    if ($status_filter !== null) {
        if ($status_filter === 'null') {
            $where_conditions[] = "(status IS NULL)";
        } else {
            $where_conditions[] = "status = ?";
            $params[] = $status_filter;
        }
    }

    // Build WHERE clause
    if (!empty($where_conditions)) {
        $sql .= " WHERE " . implode(" AND ", $where_conditions);
    }

    // Order by relevance if searching, otherwise by title
    if (!empty($search_term)) {
        $sql .= " ORDER BY relevance_score DESC, title";
    } else {
        $sql .= " ORDER BY title";
    }

    // Apply limit if specified
    if (isset($options['limit']) && is_numeric($options['limit'])) {
        $sql .= " LIMIT " . intval($options['limit']);
    }

    $results = getMultipleRowsSQLite($sql, $params);

    // Log search for analytics
    logSegmentSearch($search_term, $status_filter, count($results), $options);

    return $results;
}

/**
 * LEAGUE CSV GENERATION FUNCTIONS
 */

function generateFullCSVFileWithLeague($template_id, $format = 'csv', $options = [])
{
    checkLeagueCSV();

    $start_time = microtime(true);

    try {
        // Get template
        $template = getCSVTemplate($template_id);
        if (!$template) {
            return ['success' => false, 'error' => 'Template not found'];
        }

        // Get columns
        $columns = getCSVColumns($template_id);
        if (empty($columns)) {
            return ['success' => false, 'error' => 'No columns defined for template'];
        }

        // Generate cohort data
        $cohort_result = generateCohortData($template['group_sql']);
        if (!$cohort_result['success']) {
            return [
                'success' => false,
                'error' => 'Cohort generation failed: ' . $cohort_result['error']
            ];
        }

        $cohort_rows = $cohort_result['data'];
        if (empty($cohort_rows)) {
            return [
                'success' => false,
                'error' => 'No data found for the cohort query'
            ];
        }

        // Create CSV file using League CSV
        $file_result = createCSVWithLeague($template, $columns, $cohort_rows, $options);

        if (!$file_result['success']) {
            return [
                'success' => false,
                'error' => 'Failed to create CSV file: ' . $file_result['error']
            ];
        }

        $end_time = microtime(true);
        $duration_ms = round(($end_time - $start_time) * 1000);

        // Update template last run
        updateTemplateLastRun($template_id, $duration_ms);

        return [
            'success' => true,
            'filename' => $file_result['filename'],
            'download_url' => 'csv_download.php?file=' . urlencode($file_result['filename']),
            'record_count' => $file_result['record_count'],
            'column_count' => count($columns),
            'duration_ms' => $duration_ms,
            'filesize' => formatBytes($file_result['filesize']),
            'filesize_bytes' => $file_result['filesize'],
            'template_title' => $template['title'],
            'error_count' => $file_result['error_count'] ?? 0,
            'warnings' => $file_result['warnings'] ?? []
        ];

    } catch (Exception $e) {
        error_log("CSV generation error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'duration_ms' => round((microtime(true) - $start_time) * 1000)
        ];
    }
}

function createCSVWithLeague($template, $columns, $cohort_rows, $options = [])
{
    try {
        // Create directory if it doesn't exist
        $csv_dir = __DIR__ . '/generated_csv/';
        if (!is_dir($csv_dir)) {
            if (!mkdir($csv_dir, 0755, true)) {
                throw new Exception('Cannot create CSV directory: ' . $csv_dir);
            }
        }

        // Generate filename
        $filename = generateCSVFilename($template['title']);
        $filepath = $csv_dir . $filename;

        // Create CSV Writer
        $csv = Writer::createFromPath($filepath, 'w+');

        // Set options
        $csv->setDelimiter($options['delimiter'] ?? ',');
        $csv->setEnclosure($options['enclosure'] ?? '"');
        $csv->setEscape($options['escape'] ?? '\\');

        // Add UTF-8 BOM if requested
        if ($options['include_bom'] ?? false) {
            $csv->setOutputBOM(Writer::BOM_UTF8);
        }

        // Prepare headers
        $headers = array_map(function ($column) {
            return $column['column_title'];
        }, $columns);

        // Insert headers
        $csv->insertOne($headers);

        // Process data rows
        $processed_count = 0;
        $error_count = 0;
        $batch_size = $options['batch_size'] ?? 100;
        $max_rows = $options['max_rows'] ?? 10000; // Safety limit

        $data_batch = [];

        foreach ($cohort_rows as $index => $patient) {
            if ($processed_count >= $max_rows) {
                break;
            }

            $row = [];
            $row_has_error = false;

            foreach ($columns as $column) {
                try {
                    $segment_value = executeSegmentForPatient($patient, $column, $template['group_sql']);

                    // Clean and format the value
                    $cleaned_value = cleanCSVValue($segment_value, $options);
                    $row[] = $cleaned_value;

                } catch (Exception $e) {
                    error_log("Error processing segment for patient: " . $e->getMessage());
                    $row[] = $options['error_value'] ?? 'ERROR';
                    $row_has_error = true;
                }
            }

            $data_batch[] = $row;
            $processed_count++;

            if ($row_has_error) {
                $error_count++;
            }

            // Insert batch when it reaches batch_size
            if (count($data_batch) >= $batch_size) {
                $csv->insertAll($data_batch);
                $data_batch = [];

                // Progress logging
                error_log("CSV Generation Progress: $processed_count / " . count($cohort_rows) . " rows processed");
            }
        }

        // Insert remaining data
        if (!empty($data_batch)) {
            $csv->insertAll($data_batch);
        }

        // Finalize and get file info
        unset($csv); // Close the file handle

        $filesize = filesize($filepath);
        if ($filesize === false) {
            throw new Exception('Failed to get file size');
        }

        $warnings = [];
        if ($error_count > 0) {
            $warnings[] = "$error_count rows had processing errors";
        }
        if ($processed_count >= $max_rows && count($cohort_rows) > $max_rows) {
            $warnings[] = "Output limited to $max_rows rows (total available: " . count($cohort_rows) . ")";
        }

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'filesize' => $filesize,
            'record_count' => $processed_count,
            'error_count' => $error_count,
            'warnings' => $warnings,
            'created_at' => date('Y-m-d H:i:s')
        ];

    } catch (Exception $e) {
        error_log("League CSV creation error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function generateCSVPreviewWithLeague($template_id, $limit = 5, $options = [])
{
    checkLeagueCSV();

    try {
        $template = getCSVTemplate($template_id);
        if (!$template) {
            return ['success' => false, 'error' => 'Template not found'];
        }

        $columns = getCSVColumns($template_id);
        if (empty($columns)) {
            return ['success' => false, 'error' => 'No columns defined for template'];
        }

        // Get limited cohort data
        $cohort_result = testCohortSQL($template['group_sql'], $limit);
        if (!$cohort_result['success']) {
            return [
                'success' => false,
                'error' => 'Cohort query failed: ' . $cohort_result['error']
            ];
        }

        $cohort_rows = $cohort_result['data'];
        if (empty($cohort_rows)) {
            return [
                'success' => false,
                'error' => 'No data found with this cohort query'
            ];
        }

        // Create in-memory CSV for preview
        $csv = Writer::createFromString('');
        $csv->setDelimiter($options['delimiter'] ?? ',');
        $csv->setEnclosure($options['enclosure'] ?? '"');

        // Headers
        $headers = array_map(function ($column) {
            return $column['column_title'];
        }, $columns);

        $csv->insertOne($headers);

        // Data rows
        $preview_rows = [];
        $successful_rows = 0;
        $processing_errors = [];

        foreach (array_slice($cohort_rows, 0, $limit) as $index => $patient) {
            $row = [];
            $patient_errors = [];
            $patient_identifier = $patient['ENCNTR_ID'] ?? $patient['encntr_id'] ?? 'Unknown';

            foreach ($columns as $column) {
                try {
                    $segment_value = executeSegmentForPatient($patient, $column, $template['group_sql']);
                    $cleaned_value = cleanCSVValue($segment_value, $options);
                    $row[] = $cleaned_value;
                } catch (Exception $e) {
                    $patient_errors[] = ['column' => $column['column_title'], 'error' => $e->getMessage()];
                    $row[] = 'ERROR';
                }
            }

            $csv->insertOne($row);
            $preview_rows[] = $row;

            if (empty($patient_errors)) {
                $successful_rows++;
            } else {
                $processing_errors[] = [
                    'patient_id' => $patient_identifier,
                    'row_number' => $index + 1,
                    'errors' => $patient_errors
                ];
            }
        }

        // Get CSV content for preview
        $csv_content = $csv->getContent();

        // Parse back to array for display (using League CSV Reader)
        $reader = Reader::createFromString($csv_content);
        $reader->setHeaderOffset(0);
        $records = iterator_to_array($reader->getRecords());

        return [
            'success' => true,
            'preview_data' => array_merge([$headers], $preview_rows),
            'csv_content' => $csv_content,
            'records' => $records,
            'record_count' => count($cohort_rows),
            'successful_rows' => $successful_rows,
            'column_count' => count($columns),
            'template_title' => $template['title'],
            'has_errors' => !empty($processing_errors),
            'processing_errors' => $processing_errors
        ];

    } catch (Exception $e) {
        error_log("CSV preview error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => 'Preview error: ' . $e->getMessage()
        ];
    }
}

/**
 * CSV READING AND IMPORT FUNCTIONS WITH LEAGUE CSV
 */

function readCSVWithLeague($filepath, $options = [])
{
    checkLeagueCSV();

    try {
        if (!file_exists($filepath)) {
            throw new Exception('CSV file not found: ' . $filepath);
        }

        $csv = Reader::createFromPath($filepath, 'r');

        // Set options
        $csv->setDelimiter($options['delimiter'] ?? ',');
        $csv->setEnclosure($options['enclosure'] ?? '"');
        $csv->setEscape($options['escape'] ?? '\\');

        // Handle header offset
        $header_offset = $options['header_offset'] ?? 0;
        if ($header_offset !== null) {
            $csv->setHeaderOffset($header_offset);
        }

        // Apply charset conversion if needed
        if (isset($options['input_encoding']) && $options['input_encoding'] !== 'UTF-8') {
            $converter = CharsetConverter::inputEncoding($options['input_encoding']);
            $csv->addFormatter($converter);
        }

        // Get records
        $stmt = Statement::create();

        // Apply limit if specified
        if (isset($options['limit'])) {
            $stmt = $stmt->limit($options['limit']);
        }

        // Apply offset if specified
        if (isset($options['offset'])) {
            $stmt = $stmt->offset($options['offset']);
        }

        $records = $stmt->process($csv);

        return [
            'success' => true,
            'data' => iterator_to_array($records),
            'headers' => $csv->getHeader(),
            'total_rows' => count($csv)
        ];

    } catch (Exception $e) {
        error_log("CSV reading error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

/**
 * EXPORT/IMPORT FUNCTIONS WITH LEAGUE CSV
 */

function exportTemplateToCSV($template_id, $options = [])
{
    checkLeagueCSV();

    try {
        $template = getCSVTemplate($template_id);
        if (!$template) {
            return ['success' => false, 'error' => 'Template not found'];
        }

        $columns = getCSVColumns($template_id);

        // Create export data structure
        $export_data = [
            'template' => $template,
            'columns' => $columns,
            'export_date' => date('Y-m-d H:i:s'),
            'version' => '1.0'
        ];

        // Create CSV export directory
        $export_dir = __DIR__ . '/exports/';
        if (!is_dir($export_dir)) {
            mkdir($export_dir, 0755, true);
        }

        // Generate filename
        $filename = 'template_export_' . $template_id . '_' . date('Y-m-d_H-i-s') . '.json';
        $filepath = $export_dir . $filename;

        // Save as JSON (templates are complex structures)
        if (file_put_contents($filepath, json_encode($export_data, JSON_PRETTY_PRINT)) === false) {
            throw new Exception('Failed to write export file');
        }

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'download_url' => 'csv_download.php?file=' . urlencode($filename) . '&type=export'
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Export error: ' . $e->getMessage()
        ];
    }
}

function importTemplateFromFile($filepath, $created_by = 'Import')
{
    try {
        if (!file_exists($filepath)) {
            throw new Exception('Import file not found');
        }

        $import_data = json_decode(file_get_contents($filepath), true);
        if (!$import_data) {
            throw new Exception('Invalid import file format');
        }

        if (!isset($import_data['template']) || !isset($import_data['columns'])) {
            throw new Exception('Import file missing required data');
        }

        $template_data = $import_data['template'];
        $columns_data = $import_data['columns'];

        // Check if template title already exists
        $original_title = $template_data['title'];
        $new_title = $original_title;
        $counter = 1;

        while (templateTitleExists($new_title)) {
            $counter++;
            $new_title = $original_title . " (Import $counter)";
        }

        // Create new template
        $create_result = createCSVTemplate([
            'title' => $new_title,
            'group_sql' => $template_data['group_sql'],
            'created_by' => $created_by
        ]);

        if (!$create_result['success']) {
            throw new Exception('Failed to create template: ' . $create_result['error']);
        }

        $new_template_id = $create_result['template_id'];

        // Import columns
        $imported_columns = 0;
        foreach ($columns_data as $column) {
            if (isset($column['sql_segment_id'])) {
                $column_result = addCSVColumn(
                    $new_template_id,
                    $column['sql_segment_id'],
                    $column['column_title'],
                    $column['column_position']
                );

                if ($column_result['success']) {
                    $imported_columns++;
                }
            }
        }

        return [
            'success' => true,
            'template_id' => $new_template_id,
            'title' => $new_title,
            'columns_imported' => $imported_columns,
            'message' => "Successfully imported template '$new_title' with $imported_columns columns"
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Import error: ' . $e->getMessage()
        ];
    }
}

/**
 * ADVANCED CSV OPERATIONS WITH LEAGUE CSV
 */

function convertCSVFormat($input_filepath, $output_format, $options = [])
{
    checkLeagueCSV();

    try {
        // Read original CSV
        $read_result = readCSVWithLeague($input_filepath, $options);
        if (!$read_result['success']) {
            return $read_result;
        }

        // Generate output filename
        $pathinfo = pathinfo($input_filepath);
        $output_filename = $pathinfo['filename'] . '_converted_' . date('Y-m-d_H-i-s');

        switch (strtolower($output_format)) {
            case 'excel':
            case 'xlsx':
                return convertCSVToExcel($read_result['data'], $read_result['headers'], $output_filename, $options);

            case 'json':
                return convertCSVToJSON($read_result['data'], $read_result['headers'], $output_filename, $options);

            case 'xml':
                return convertCSVToXML($read_result['data'], $read_result['headers'], $output_filename, $options);

            default:
                throw new Exception('Unsupported output format: ' . $output_format);
        }

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Format conversion error: ' . $e->getMessage()
        ];
    }
}

function convertCSVToJSON($data, $headers, $filename, $options = [])
{
    try {
        $json_data = [];

        foreach ($data as $row) {
            $json_row = [];
            foreach ($headers as $index => $header) {
                $json_row[$header] = $row[$index] ?? null;
            }
            $json_data[] = $json_row;
        }

        $output_dir = __DIR__ . '/generated_csv/';
        $filepath = $output_dir . $filename . '.json';

        $json_options = JSON_PRETTY_PRINT;
        if ($options['compact'] ?? false) {
            $json_options = 0;
        }

        if (file_put_contents($filepath, json_encode($json_data, $json_options)) === false) {
            throw new Exception('Failed to write JSON file');
        }

        return [
            'success' => true,
            'filename' => $filename . '.json',
            'filepath' => $filepath,
            'filesize' => filesize($filepath),
            'record_count' => count($data)
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'JSON conversion error: ' . $e->getMessage()
        ];
    }
}

function mergeCSVFiles($filepaths, $output_filename, $options = [])
{
    checkLeagueCSV();

    try {
        $output_dir = __DIR__ . '/generated_csv/';
        $output_filepath = $output_dir . $output_filename;

        $csv = Writer::createFromPath($output_filepath, 'w+');
        $csv->setDelimiter($options['delimiter'] ?? ',');

        $headers_written = false;
        $total_records = 0;

        foreach ($filepaths as $filepath) {
            if (!file_exists($filepath)) {
                continue;
            }

            $read_result = readCSVWithLeague($filepath, $options);
            if (!$read_result['success']) {
                continue;
            }

            // Write headers from first file only
            if (!$headers_written && !empty($read_result['headers'])) {
                $csv->insertOne($read_result['headers']);
                $headers_written = true;
            }

            // Write data
            if (!empty($read_result['data'])) {
                $csv->insertAll($read_result['data']);
                $total_records += count($read_result['data']);
            }
        }

        return [
            'success' => true,
            'filename' => $output_filename,
            'filepath' => $output_filepath,
            'filesize' => filesize($output_filepath),
            'record_count' => $total_records,
            'files_merged' => count($filepaths)
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Merge error: ' . $e->getMessage()
        ];
    }
}

/**
 * CSV STATISTICS AND ANALYSIS WITH LEAGUE CSV
 */

function analyzeCSVFile($filepath, $options = [])
{
    checkLeagueCSV();

    try {
        $read_result = readCSVWithLeague($filepath, array_merge($options, ['limit' => 1000]));
        if (!$read_result['success']) {
            return $read_result;
        }

        $data = $read_result['data'];
        $headers = $read_result['headers'];

        $analysis = [
            'file_info' => [
                'filename' => basename($filepath),
                'filesize' => formatBytes(filesize($filepath)),
                'total_rows' => count($data),
                'total_columns' => count($headers)
            ],
            'columns' => [],
            'data_quality' => [
                'empty_rows' => 0,
                'duplicate_rows' => 0,
                'null_values' => 0
            ]
        ];

        // Analyze each column
        foreach ($headers as $column_index => $header) {
            $column_data = array_column($data, $column_index);

            $analysis['columns'][$header] = [
                'type' => detectColumnType($column_data),
                'null_count' => count(array_filter($column_data, function ($v) {
                    return $v === null || $v === '';
                })),
                'unique_count' => count(array_unique($column_data)),
                'sample_values' => array_slice(array_unique($column_data), 0, 5)
            ];

            if (is_numeric_column($column_data)) {
                $numeric_values = array_filter($column_data, 'is_numeric');
                if (!empty($numeric_values)) {
                    $analysis['columns'][$header]['statistics'] = [
                        'min' => min($numeric_values),
                        'max' => max($numeric_values),
                        'avg' => array_sum($numeric_values) / count($numeric_values)
                    ];
                }
            }
        }

        // Data quality checks
        foreach ($data as $row) {
            if (empty(array_filter($row))) {
                $analysis['data_quality']['empty_rows']++;
            }

            $analysis['data_quality']['null_values'] += count(array_filter($row, function ($v) {
                return $v === null || $v === '';
            }));
        }

        return [
            'success' => true,
            'analysis' => $analysis
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Analysis error: ' . $e->getMessage()
        ];
    }
}

function detectColumnType($column_data)
{
    $sample = array_filter(array_slice($column_data, 0, 100));

    if (empty($sample)) {
        return 'empty';
    }

    $numeric_count = 0;
    $date_count = 0;

    foreach ($sample as $value) {
        if (is_numeric($value)) {
            $numeric_count++;
        } elseif (strtotime($value) !== false) {
            $date_count++;
        }
    }

    $total = count($sample);

    if ($numeric_count / $total > 0.8) {
        return 'numeric';
    } elseif ($date_count / $total > 0.6) {
        return 'date';
    } else {
        return 'text';
    }
}

function is_numeric_column($column_data)
{
    $sample = array_filter(array_slice($column_data, 0, 50));
    $numeric_count = count(array_filter($sample, 'is_numeric'));
    return $numeric_count / count($sample) > 0.7;
}

function validateCSVWithLeague($filepath, $validation_rules = [])
{
    checkLeagueCSV();

    try {
        $read_result = readCSVWithLeague($filepath, ['limit' => 100]);

        if (!$read_result['success']) {
            return $read_result;
        }

        $data = $read_result['data'];
        $headers = $read_result['headers'];

        $validation_errors = [];
        $validation_warnings = [];

        // Header validation
        if (!empty($validation_rules['required_headers'])) {
            $missing_headers = array_diff($validation_rules['required_headers'], $headers);
            if (!empty($missing_headers)) {
                $validation_errors[] = 'Missing required headers: ' . implode(', ', $missing_headers);
            }
        }

        // Row validation (sample)
        $sample_size = min(10, count($data));
        foreach (array_slice($data, 0, $sample_size) as $row_index => $row) {
            // Check for empty rows
            if (empty(array_filter($row))) {
                $validation_warnings[] = "Row " . ($row_index + 2) . " appears to be empty";
            }

            // Custom validation rules
            if (isset($validation_rules['row_validator']) && is_callable($validation_rules['row_validator'])) {
                $row_errors = call_user_func($validation_rules['row_validator'], $row, $row_index, $headers);
                if (!empty($row_errors)) {
                    $validation_errors = array_merge($validation_errors, $row_errors);
                }
            }
        }

        return [
            'success' => true,
            'is_valid' => empty($validation_errors),
            'errors' => $validation_errors,
            'warnings' => $validation_warnings,
            'sample_data' => array_slice($data, 0, 5),
            'headers' => $headers,
            'total_rows' => count($data)
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Validation error: ' . $e->getMessage()
        ];
    }
}

/**
 * CORE DATA PROCESSING FUNCTIONS
 */

function generateCohortData($group_sql)
{
    try {
        error_log("Generating cohort with SQL: " . $group_sql);

        // Add safety limit
        if (stripos($group_sql, 'ROWNUM') === false && stripos($group_sql, 'FETCH FIRST') === false) {
            $limited_sql = "SELECT * FROM ($group_sql) WHERE ROWNUM <= 10000";
        } else {
            $limited_sql = $group_sql;
        }

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($limited_sql, [], '_cohort', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => $result['error']
            ];
        }

        return [
            'success' => true,
            'data' => $result['rows'],
            'count' => count($result['rows'])
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => $e->getMessage()
        ];
    }
}

function executeSegmentForPatient($patient, $column, $cohort_sql)
{
    try {
        // Get segment details
        $segment = getSegmentById($column['sql_segment_id']);
        if (!$segment) {
            return '';
        }

        $value_expr = $segment['segment_value_expr'];
        $dt_expr = $segment['segment_dt_expr'] ?? 'NULL';

        if (!$value_expr) {
            return '';
        }

        // Build query using CTE structure
        $dt_expr_sql = ($dt_expr === 'NULL' || strtolower(trim($dt_expr)) === 'null')
            ? 'NULL'
            : "TO_CHAR($dt_expr, 'YYYY-MM-DD HH24:MI:SS')";

        $encntr_id = $patient['ENCNTR_ID'] ?? $patient['encntr_id'];

        $sql = <<<SQL
WITH cohort AS (
    $cohort_sql
)
SELECT $value_expr AS segment_value, $dt_expr_sql AS segment_dt_tm
FROM cohort a
WHERE a.encntr_id = $encntr_id
SQL;

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($sql, [], '_segment', $conn);

        if ($result['error'] || empty($result['rows'])) {
            error_log("Segment execution failed for encntr_id $encntr_id: " . ($result['error'] ?? 'No rows returned'));
            return '';
        }

        $segment_value = $result['rows'][0]['SEGMENT_VALUE'] ?? '';

        // Handle NULL values
        if ($segment_value === null || strtoupper(trim($segment_value)) === 'NULL') {
            return '';
        }

        return $segment_value;

    } catch (Exception $e) {
        error_log("Segment execution error: " . $e->getMessage());
        return '';
    }
}

function testCohortSQL($sql, $limit = 5)
{
    try {
        // Add Oracle-compatible row limiting
        if (stripos($sql, 'FETCH FIRST') === false && stripos($sql, 'ROWNUM') === false) {
            $test_sql = "SELECT * FROM ($sql) WHERE ROWNUM <= $limit";
        } else {
            $test_sql = $sql;
        }

        error_log("Testing cohort SQL: " . $test_sql);

        $conn = connectToOracle('dashboard');
        $result = getOracleRowsWithErrors($test_sql, [], '_cohort_test', $conn);

        if ($result['error']) {
            return [
                'success' => false,
                'error' => $result['error'],
                'sql' => $test_sql
            ];
        }

        return [
            'success' => true,
            'data' => $result['rows'],
            'record_count' => count($result['rows']),
            'sql' => $test_sql
        ];

    } catch (Exception $e) {
        error_log("Cohort test error: " . $e->getMessage());
        return [
            'success' => false,
            'error' => $e->getMessage(),
            'sql' => $test_sql ?? $sql
        ];
    }
}

/**
 * UTILITY AND HELPER FUNCTIONS
 */

function updateTemplateLastRun($template_id, $duration_ms)
{
    $sql = "UPDATE csv_templates SET last_run_duration = ? WHERE id = ?";
    return executeSQLite($sql, [$duration_ms, $template_id]);
}

function logSegmentSearch($search_term, $status_filter, $result_count, $options = [])
{
    $log_entry = [
        'timestamp' => date('Y-m-d H:i:s'),
        'action' => 'segment_search',
        'search_term' => $search_term,
        'status_filter' => $status_filter,
        'result_count' => $result_count,
        'options' => $options,
        'user' => $_SESSION['username'] ?? 'System',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown'
    ];

    error_log("CSV Framework Search: " . json_encode($log_entry));
}

function templateTitleExists($title)
{
    $sql = "SELECT COUNT(*) FROM csv_templates WHERE title = ?";
    $count = getScalarValueSQLite($sql, [$title]);
    return $count > 0;
}

function validateCohortSQL($sql)
{
    $errors = [];
    $warnings = [];

    // Basic validation
    if (empty(trim($sql))) {
        $errors[] = 'SQL cannot be empty';
        return ['errors' => $errors, 'warnings' => $warnings];
    }

    // Check for required SELECT
    if (!preg_match('/\bSELECT\b/i', $sql)) {
        $errors[] = 'SQL must contain a SELECT statement';
    }

    // Check for dangerous operations
    $dangerous_keywords = ['DROP', 'DELETE', 'UPDATE', 'INSERT', 'ALTER', 'CREATE', 'TRUNCATE'];
    foreach ($dangerous_keywords as $keyword) {
        if (preg_match('/\b' . $keyword . '\b/i', $sql)) {
            $errors[] = "Dangerous operation detected: $keyword";
        }
    }

    // Check for required fields
    if (!preg_match('/\bencntr_id\b/i', $sql)) {
        $warnings[] = 'Cohort SQL should include encntr_id field';
    }

    return ['errors' => $errors, 'warnings' => $warnings];
}

/**
 * HELPER FUNCTIONS
 */

function cleanCSVValue($value, $options = [])
{
    // Handle null/empty values
    if ($value === null || $value === '') {
        return $options['null_value'] ?? '';
    }

    // Convert to string
    $value = (string) $value;

    // Trim whitespace unless disabled
    if (!isset($options['trim']) || $options['trim']) {
        $value = trim($value);
    }

    // Remove control characters
    if ($options['remove_control_chars'] ?? true) {
        $value = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $value);
    }

    // Handle line breaks
    if ($options['preserve_line_breaks'] ?? false) {
        // Keep line breaks but normalize them
        $value = str_replace(["\r\n", "\r"], "\n", $value);
    } else {
        // Remove line breaks
        $value = str_replace(["\r\n", "\r", "\n"], ' ', $value);
    }

    // Limit length if specified
    if (isset($options['max_length']) && strlen($value) > $options['max_length']) {
        $value = substr($value, 0, $options['max_length']);
        if ($options['truncate_indicator'] ?? false) {
            $value .= '...';
        }
    }

    return $value;
}

function generateCSVFilename($template_title, $suffix = '')
{
    // Sanitize template title for filename
    $safe_title = preg_replace('/[^a-z0-9\-_]/i', '_', $template_title);
    $safe_title = preg_replace('/_+/', '_', $safe_title);
    $safe_title = trim($safe_title, '_');
    $safe_title = strtolower($safe_title);

    // Limit length to prevent filesystem issues
    if (strlen($safe_title) > 50) {
        $safe_title = substr($safe_title, 0, 50);
    }

    // Add timestamp and suffix
    $timestamp = date('Y-m-d_H-i-s');
    $filename = $safe_title . '_' . $timestamp;

    if (!empty($suffix)) {
        $filename .= '_' . $suffix;
    }

    return $filename . '.csv';
}

function formatBytes($size, $precision = 2)
{
    if ($size <= 0)
        return '0 B';

    $units = ['B', 'KB', 'MB', 'GB', 'TB'];
    $base = log($size, 1024);

    return round(pow(1024, $base - floor($base)), $precision) . ' ' . $units[floor($base)];
}

/**
 * STATISTICS FUNCTIONS
 */

function getCSVStats()
{
    try {
        $pdo = connectToSQLite();

        $stats = [
            'total_templates' => 0,
            'active_templates' => 0,
            'total_segments' => 0,
            'working_segments' => 0,
            'recent_generations' => 0
        ];

        // Template stats
        $stmt = $pdo->query("SELECT COUNT(*) FROM csv_templates");
        $stats['total_templates'] = $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM csv_templates WHERE active = 1");
        $stats['active_templates'] = $stmt->fetchColumn();

        // Segment stats
        $stmt = $pdo->query("SELECT COUNT(*) FROM sql_segments");
        $stats['total_segments'] = $stmt->fetchColumn();

        $stmt = $pdo->query("SELECT COUNT(*) FROM sql_segments WHERE status = 2");
        $stats['working_segments'] = $stmt->fetchColumn();

        // Recent generations (last 7 days)
        $recent_date = date('Y-m-d H:i:s', strtotime('-7 days'));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM csv_templates WHERE last_run_duration IS NOT NULL AND when_created >= ?");
        $stmt->execute([$recent_date]);
        $stats['recent_generations'] = $stmt->fetchColumn();

        return $stats;

    } catch (Exception $e) {
        error_log("Error getting CSV stats: " . $e->getMessage());
        return [
            'total_templates' => 0,
            'active_templates' => 0,
            'total_segments' => 0,
            'working_segments' => 0,
            'recent_generations' => 0
        ];
    }
}

/**
 * LEGACY COMPATIBILITY FUNCTIONS
 */

function handleCSVError($error_message, $context = [])
{
    $error_data = [
        'error' => $error_message,
        'context' => $context,
        'timestamp' => date('Y-m-d H:i:s'),
        'user' => $_SESSION['username'] ?? 'System',
        'file' => basename(__FILE__),
        'line' => __LINE__
    ];

    error_log("CSV Utils Error: " . json_encode($error_data));

    return [
        'success' => false,
        'error' => $error_message,
        'error_id' => uniqid('csv_err_'),
        'timestamp' => time()
    ];
}

function logCSVOperation($operation, $template_id = null, $details = [])
{
    $log_data = [
        'timestamp' => date('Y-m-d H:i:s'),
        'operation' => $operation,
        'template_id' => $template_id,
        'details' => $details,
        'user' => $_SESSION['username'] ?? 'System',
        'ip' => $_SERVER['REMOTE_ADDR'] ?? 'Unknown',
        'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown'
    ];

    error_log("CSV Operation Log: " . json_encode($log_data));
}

/**
 * CONVERSION FUNCTIONS
 */

function convertCSVToXML($data, $headers, $filename, $options = [])
{
    try {
        $xml = new DOMDocument('1.0', 'UTF-8');
        $xml->formatOutput = true;

        $root = $xml->createElement('csv_data');
        $xml->appendChild($root);

        // Add metadata
        $metadata = $xml->createElement('metadata');
        $metadata->appendChild($xml->createElement('filename', $filename));
        $metadata->appendChild($xml->createElement('created', date('Y-m-d H:i:s')));
        $metadata->appendChild($xml->createElement('record_count', count($data)));
        $metadata->appendChild($xml->createElement('column_count', count($headers)));
        $root->appendChild($metadata);

        // Add data
        $records_element = $xml->createElement('records');
        $root->appendChild($records_element);

        foreach ($data as $row) {
            $record = $xml->createElement('record');
            foreach ($headers as $index => $header) {
                $field = $xml->createElement(preg_replace('/[^a-zA-Z0-9_]/', '_', $header));
                $field->appendChild($xml->createTextNode($row[$index] ?? ''));
                $record->appendChild($field);
            }
            $records_element->appendChild($record);
        }

        $output_dir = __DIR__ . '/generated_csv/';
        $filepath = $output_dir . $filename . '.xml';

        if ($xml->save($filepath) === false) {
            throw new Exception('Failed to write XML file');
        }

        return [
            'success' => true,
            'filename' => $filename . '.xml',
            'filepath' => $filepath,
            'filesize' => filesize($filepath),
            'record_count' => count($data)
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'XML conversion error: ' . $e->getMessage()
        ];
    }
}

function convertCSVToExcel($data, $headers, $filename, $options = [])
{
    try {
        // This would require PHPSpreadsheet library
        // For now, return error suggesting CSV format
        return [
            'success' => false,
            'error' => 'Excel conversion requires PHPSpreadsheet library. Use CSV format instead.'
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Excel conversion error: ' . $e->getMessage()
        ];
    }
}

/**
 * FILE MANAGEMENT FUNCTIONS
 */

function getGeneratedCSVFiles($limit = 50)
{
    $csv_dir = __DIR__ . '/generated_csv/';

    if (!is_dir($csv_dir)) {
        return [];
    }

    $files = glob($csv_dir . '*.csv');
    $file_list = [];

    foreach ($files as $filepath) {
        $file_info = [
            'filename' => basename($filepath),
            'filepath' => $filepath,
            'filesize' => filesize($filepath),
            'filesize_formatted' => formatBytes(filesize($filepath)),
            'created' => date('Y-m-d H:i:s', filemtime($filepath)),
            'age_hours' => round((time() - filemtime($filepath)) / 3600, 1)
        ];

        $file_list[] = $file_info;
    }

    // Sort by creation time (newest first)
    usort($file_list, function ($a, $b) {
        return strcmp($b['created'], $a['created']);
    });

    return array_slice($file_list, 0, $limit);
}

function cleanupOldCSVFiles($max_age_hours = 168) // Default: 7 days
{
    $csv_dir = __DIR__ . '/generated_csv/';

    if (!is_dir($csv_dir)) {
        return ['success' => true, 'deleted_count' => 0];
    }

    $files = glob($csv_dir . '*.csv');
    $deleted_count = 0;
    $total_size_freed = 0;

    foreach ($files as $filepath) {
        $age_hours = (time() - filemtime($filepath)) / 3600;

        if ($age_hours > $max_age_hours) {
            $filesize = filesize($filepath);
            if (unlink($filepath)) {
                $deleted_count++;
                $total_size_freed += $filesize;
            }
        }
    }

    return [
        'success' => true,
        'deleted_count' => $deleted_count,
        'size_freed' => formatBytes($total_size_freed),
        'max_age_hours' => $max_age_hours
    ];
}

function deleteCSVFile($filename)
{
    $csv_dir = __DIR__ . '/generated_csv/';
    $filepath = $csv_dir . basename($filename); // Security: only allow filenames, not paths

    if (!file_exists($filepath)) {
        return ['success' => false, 'error' => 'File not found'];
    }

    if (unlink($filepath)) {
        return ['success' => true, 'message' => 'File deleted successfully'];
    } else {
        return ['success' => false, 'error' => 'Failed to delete file'];
    }
}

/**
 * PREVIEW AND TESTING FUNCTIONS
 */

function previewCSVFile($filename, $limit = 10)
{
    $csv_dir = __DIR__ . '/generated_csv/';
    $filepath = $csv_dir . basename($filename);

    if (!file_exists($filepath)) {
        return ['success' => false, 'error' => 'File not found'];
    }

    try {
        $read_result = readCSVWithLeague($filepath, ['limit' => $limit]);

        if (!$read_result['success']) {
            return $read_result;
        }

        return [
            'success' => true,
            'filename' => $filename,
            'headers' => $read_result['headers'],
            'preview_data' => $read_result['data'],
            'total_rows' => $read_result['total_rows'],
            'filesize' => formatBytes(filesize($filepath))
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Preview error: ' . $e->getMessage()
        ];
    }
}

/**
 * TEMPLATE VALIDATION FUNCTIONS
 */

function validateTemplateBeforeGeneration($template_id)
{
    $errors = [];
    $warnings = [];

    try {
        // Check template exists
        $template = getCSVTemplate($template_id);
        if (!$template) {
            $errors[] = 'Template not found';
            return ['valid' => false, 'errors' => $errors, 'warnings' => $warnings];
        }

        // Validate cohort SQL
        $sql_validation = validateCohortSQL($template['group_sql']);
        $errors = array_merge($errors, $sql_validation['errors']);
        $warnings = array_merge($warnings, $sql_validation['warnings']);

        // Check for columns
        $columns = getCSVColumns($template_id);
        if (empty($columns)) {
            $errors[] = 'No columns defined for template';
        } else {
            // Validate each column's segment
            foreach ($columns as $column) {
                $segment = getSegmentById($column['sql_segment_id']);
                if (!$segment) {
                    $errors[] = "Column '{$column['column_title']}' references invalid segment";
                } elseif (empty($segment['segment_value_expr'])) {
                    $warnings[] = "Column '{$column['column_title']}' has empty segment expression";
                }
            }
        }

        // Test cohort query
        $cohort_test = testCohortSQL($template['group_sql'], 1);
        if (!$cohort_test['success']) {
            $errors[] = 'Cohort SQL test failed: ' . $cohort_test['error'];
        }

    } catch (Exception $e) {
        $errors[] = 'Validation error: ' . $e->getMessage();
    }

    return [
        'valid' => empty($errors),
        'errors' => $errors,
        'warnings' => $warnings
    ];
}

/**
 * BATCH OPERATIONS
 */

function bulkGenerateCSVs($template_ids, $options = [])
{
    $results = [];
    $successful = 0;
    $failed = 0;

    foreach ($template_ids as $template_id) {
        $result = generateFullCSVFileWithLeague($template_id, 'csv', $options);

        $results[] = [
            'template_id' => $template_id,
            'result' => $result
        ];

        if ($result['success']) {
            $successful++;
        } else {
            $failed++;
        }
    }

    return [
        'success' => true,
        'total_processed' => count($template_ids),
        'successful' => $successful,
        'failed' => $failed,
        'results' => $results
    ];
}

/**
 * BACKUP AND RESTORE FUNCTIONS
 */

function backupAllTemplates($include_data = false)
{
    try {
        $templates = getAllCSVTemplates();
        $backup_data = [
            'version' => '1.0',
            'backup_date' => date('Y-m-d H:i:s'),
            'templates' => [],
            'segments' => getAvailableSegments()
        ];

        foreach ($templates as $template) {
            $template_backup = [
                'template' => $template,
                'columns' => getCSVColumns($template['id'])
            ];

            if ($include_data) {
                // Include sample data if requested
                $preview = generateCSVPreviewWithLeague($template['id'], 5);
                if ($preview['success']) {
                    $template_backup['sample_data'] = $preview['preview_data'];
                }
            }

            $backup_data['templates'][] = $template_backup;
        }

        $backup_dir = __DIR__ . '/backups/';
        if (!is_dir($backup_dir)) {
            mkdir($backup_dir, 0755, true);
        }

        $filename = 'csv_framework_backup_' . date('Y-m-d_H-i-s') . '.json';
        $filepath = $backup_dir . $filename;

        if (file_put_contents($filepath, json_encode($backup_data, JSON_PRETTY_PRINT)) === false) {
            throw new Exception('Failed to write backup file');
        }

        return [
            'success' => true,
            'filename' => $filename,
            'filepath' => $filepath,
            'template_count' => count($templates),
            'filesize' => formatBytes(filesize($filepath))
        ];

    } catch (Exception $e) {
        return [
            'success' => false,
            'error' => 'Backup error: ' . $e->getMessage()
        ];
    }
}

// End of file - ensure no output after this closing tag
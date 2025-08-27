<?php
// Include all required utilities
include_once 'sqlite_utils.php';
include_once 'oracle_utils.php';
include_once 'general_utils.php';
include_once 'dashboard_shared_utils.php';
include_once 'dsst.php'; // Contains the testing functions

// Step 1: Find the RFL Inpatients dashboard
function findRFLDashboard()
{
    $sql = "SELECT id, title, group_sql, active FROM dashboards WHERE title = '50 RFL Inpatients' LIMIT 1";
    $result = getMultipleRowsSQLite($sql, []);

    if (empty($result)) {
        throw new Exception("Dashboard '50 RFL Inpatients' not found");
    }

    return $result[0];
}

// Step 2: Get real cohort data
function getRealCohortData($dashboard)
{
    echo "Getting cohort data for dashboard: " . $dashboard['title'] . "\n";

    // Use the existing function to get real patient data
    $cohort = getDashboardCohortFixed($dashboard['group_sql'], 20);

    if (empty($cohort)) {
        throw new Exception("No patients found in cohort");
    }

    echo "Retrieved " . count($cohort) . " patients from cohort\n";
    return $cohort;
}

// Step 3: Get all SQL segments
function getAllRealSegments()
{
    echo "Retrieving all SQL segments...\n";

    // Get segments with full details
    $sql = "SELECT id, title, segment_value_expr, segment_dt_expr, status, required_parameters, execution_msec FROM sql_segments ORDER BY title";
    $segments = getMultipleRowsSQLite($sql, []);

    echo "Found " . count($segments) . " SQL segments\n";
    return $segments;
}

// Step 4: Test all segments against cohort
function testAllSegmentsAgainstRealCohort($cohort_data, $dashboard_info)
{
    echo "Starting comprehensive segment testing...\n";

    $segments = getAllRealSegments();
    $all_results = [];

    foreach ($segments as $segment) {
        echo "Testing segment: " . $segment['title'] . " (ID: " . $segment['id'] . ")\n";

        $segment_results = [];
        $success_with_data = 0;
        $success_null = 0;
        $failures = 0;
        $param_errors = 0;

        foreach ($cohort_data as $patient) {
            // Use the actual testing function
            $result = executeSegmentForCohortRow($patient, $segment, $dashboard_info);

            $patient_result = [
                'patient_id' => $patient['ENCNTR_ID'],
                'patient_name' => $patient['NAME_FULL_FORMATTED'],
                'age' => $patient['AGE'] ?? 'N/A',
                'bed' => $patient['BED_LABEL'] ?? 'N/A',
                'success' => $result['success'],
                'has_data' => $result['has_data'],
                'value' => $result['value'],
                'datetime' => $result['datetime'],
                'error' => $result['error'],
                'execution_time_ms' => $result['execution_msec']
            ];

            // Count results
            if ($result['parameter_status'] && !$result['parameter_status']['has_all']) {
                $param_errors++;
                $patient_result['parameter_error'] = true;
                $patient_result['missing_params'] = $result['parameter_status']['missing'];
            } elseif ($result['success']) {
                if ($result['has_data']) {
                    $success_with_data++;
                } else {
                    $success_null++;
                }
            } else {
                $failures++;
            }

            $segment_results[] = $patient_result;
        }

        // Calculate overall status for segment
        $total_tested = count($cohort_data);
        $valid_tests = $total_tested - $param_errors;
        $overall_status = null;

        if ($valid_tests > 0) {
            if ($success_with_data > 0) {
                $overall_status = 2; // SUCCESS WITH DATA
            } elseif ($success_null > 0) {
                $overall_status = 1; // SUCCESS (NULL)
            } else {
                $overall_status = -1; // FAILED
            }
        }

        $summary = [
            'segment_id' => $segment['id'],
            'segment_title' => $segment['title'],
            'segment_value_expr' => $segment['segment_value_expr'],
            'segment_dt_expr' => $segment['segment_dt_expr'],
            'current_status' => $segment['status'],
            'new_status' => $overall_status,
            'total_tested' => $total_tested,
            'success_with_data' => $success_with_data,
            'success_null' => $success_null,
            'failures' => $failures,
            'parameter_errors' => $param_errors,
            'success_rate_percent' => $valid_tests > 0 ? round((($success_with_data + $success_null) / $valid_tests) * 100, 1) : 0,
            'avg_execution_time_ms' => calculateAverageExecutionTime($segment_results)
        ];

        $all_results[] = [
            'summary' => $summary,
            'patient_details' => $segment_results
        ];

        echo "  Results: {$success_with_data} with data, {$success_null} null, {$failures} failed, {$param_errors} param errors\n";
    }

    return $all_results;
}

// Helper function
function calculateAverageExecutionTime($results)
{
    $times = array_filter(array_column($results, 'execution_time_ms'), function ($time) {
        return $time !== null && is_numeric($time);
    });

    return !empty($times) ? round(array_sum($times) / count($times), 2) : null;
}

// Main execution function
function executeRFLSegmentTesting()
{
    try {
        echo "=== RFL Inpatient Dashboard SQL Segment Testing ===\n\n";

        // Step 1: Get dashboard
        $dashboard = findRFLDashboard();

        // Step 2: Get cohort
        $cohort = getRealCohortData($dashboard);

        // Step 3: Test all segments
        $results = testAllSegmentsAgainstRealCohort($cohort, $dashboard);

        // Step 4: Generate Excel export
        generateExcelReport($results, $dashboard, $cohort);

        echo "\n=== Testing Complete ===\n";

        return $results;

    } catch (Exception $e) {
        echo "ERROR: " . $e->getMessage() . "\n";
        return false;
    }
}

// Excel export function
function generateExcelReport($results, $dashboard, $cohort)
{
    // This would use the phpoffice/phpspreadsheet library
    // or generate CSV files that can be opened in Excel

    echo "Generating Excel report...\n";

    // Summary data for Excel
    $summary_data = [];
    foreach ($results as $result) {
        $summary_data[] = $result['summary'];
    }

    // Export summary as CSV (can be opened in Excel)
    $csv_filename = "RFL_Segment_Test_Summary_" . date('Y-m-d_H-i-s') . ".csv";
    $csv_file = fopen($csv_filename, 'w');

    // Write headers
    $headers = [
        'Segment ID',
        'Segment Title',
        'Current Status',
        'New Status',
        'Total Tested',
        'Success With Data',
        'Success NULL',
        'Failures',
        'Parameter Errors',
        'Success Rate %',
        'Avg Execution Time (ms)'
    ];
    fputcsv($csv_file, $headers);

    // Write data
    foreach ($summary_data as $summary) {
        $row = [
            $summary['segment_id'],
            $summary['segment_title'],
            $summary['current_status'] ?? 'NULL',
            $summary['new_status'] ?? 'NULL',
            $summary['total_tested'],
            $summary['success_with_data'],
            $summary['success_null'],
            $summary['failures'],
            $summary['parameter_errors'],
            $summary['success_rate_percent'],
            $summary['avg_execution_time_ms'] ?? 'NULL'
        ];
        fputcsv($csv_file, $row);
    }

    fclose($csv_file);
    echo "Excel-compatible CSV exported: $csv_filename\n";
}

// Execute the testing
if (php_sapi_name() === 'cli') {
    // Command line execution
    executeRFLSegmentTesting();
} else {
    // Web execution
    echo "<pre>";
    executeRFLSegmentTesting();
    echo "</pre>";
}

?>
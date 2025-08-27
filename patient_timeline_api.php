<?php
/**
 * Enhanced Patient Timeline API with Location Support and MRN Lookup
 * Fetches clinical events, orders data, location history, and patient MRN for a specific encounter
 */

// Prevent any output before JSON
ini_set('display_errors', 0);
error_reporting(0);
require_once 'enhanced_logger.php';
// Clean any previous output
while (ob_get_level()) {
    ob_end_clean();
}

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    echo json_encode(['status' => 'options_ok']);
    exit;
}

// Load Oracle utilities
if (!file_exists('oracle_utils.php')) {
    echo json_encode([
        'success' => false,
        'message' => 'oracle_utils.php not found'
    ]);
    exit;
}

try {
    require_once 'oracle_utils.php';
} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to load oracle_utils.php: ' . $e->getMessage()
    ]);
    exit;
}

// Get and validate input
$rawInput = file_get_contents('php://input');
if (empty($rawInput)) {
    echo json_encode([
        'success' => false,
        'message' => 'No input received'
    ]);
    exit;
}

$input = json_decode($rawInput, true);
if (json_last_error() !== JSON_ERROR_NONE) {
    echo json_encode([
        'success' => false,
        'message' => 'Invalid JSON input: ' . json_last_error_msg()
    ]);
    exit;
}

$action = $input['action'] ?? '';
$encntrId = intval($input['encntr_id'] ?? 0);

if ($encntrId <= 0) {
    echo json_encode([
        'success' => false,
        'message' => 'Valid encounter ID required'
    ]);
    exit;
}

try {
    switch ($action) {
        case 'get_timeline_data':
            $includeLocations = $input['include_locations'] ?? false;
            $timelineData = getTimelineData($encntrId, $includeLocations);
            echo json_encode($timelineData);
            break;

        case 'get_patient_mrn':
            $mrnData = getPatientMrn($encntrId);
            echo json_encode($mrnData);
            break;

        default:
            echo json_encode([
                'success' => false,
                'message' => 'Invalid action. Expected: get_timeline_data or get_patient_mrn'
            ]);
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Failed to process request: ' . $e->getMessage(),
        'debug' => [
            'action' => $action,
            'encntr_id' => $encntrId,
            'error_file' => $e->getFile(),
            'error_line' => $e->getLine()
        ]
    ]);
}

function getPatientMrn($encntrId)
{
    $startTime = microtime(true);

    try {
        $sql = "
            SELECT LISTAGG(alias, '/') WITHIN GROUP (ORDER BY alias) AS mrn_list
            FROM encntr_alias 
            WHERE alias_pool_cd = 20370049 
            AND active_ind = 1 
            AND encntr_id = :encntr_id
        ";

        $params = [':encntr_id' => $encntrId];
        //        $result = getSingleRow($sql, $params);
        enhancedLog("SQL for MRN lookup: " . $sql);
        $result = getOracleRowsWithErrors($sql, $params)['rows'][0];
        enhancedLog("MRN lookup result for encounter $encntrId: " . $result);

        $queryTime = round((microtime(true) - $startTime) * 1000, 2);

        if ($result && !empty($result['MRN_LIST'])) {
            return [
                'success' => true,
                'mrn' => $result['MRN_LIST'],
                'encntr_id' => $encntrId,
                'query_time_ms' => $queryTime,
                'timestamp' => date('Y-m-d H:i:s')
            ];
        } else {
            return [
                'success' => false,
                'message' => 'No MRN found for this encounter',
                'mrn' => null,
                'encntr_id' => $encntrId,
                'query_time_ms' => $queryTime
            ];
        }

    } catch (Exception $e) {
        error_log("Failed to get MRN for encounter $encntrId: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'MRN lookup failed: ' . $e->getMessage(),
            'mrn' => null,
            'encntr_id' => $encntrId
        ];
    }
}

function getTimelineData($encntrId, $includeLocations = false)
{
    $startTime = microtime(true);

    try {
        // Get clinical events
        $clinicalEvents = getClinicalEvents($encntrId);

        // Get orders data
        $orders = getOrdersData($encntrId);

        // Get location data if requested
        $locations = [];
        if ($includeLocations) {
            $locations = getLocationHistory($encntrId);
        }

        $queryTime = round((microtime(true) - $startTime) * 1000, 2);

        return [
            'success' => true,
            'encntr_id' => $encntrId,
            'clinical_events' => $clinicalEvents,
            'orders' => $orders,
            'locations' => $locations,
            'clinical_events_count' => count($clinicalEvents),
            'orders_count' => count($orders),
            'locations_count' => count($locations),
            'query_time_ms' => $queryTime,
            'timestamp' => date('Y-m-d H:i:s')
        ];

    } catch (Exception $e) {
        error_log("Timeline data retrieval failed for encounter $encntrId: " . $e->getMessage());
        return [
            'success' => false,
            'message' => 'Timeline data retrieval failed: ' . $e->getMessage(),
            'encntr_id' => $encntrId,
            'clinical_events' => [],
            'orders' => [],
            'locations' => []
        ];
    }
}

function getClinicalEvents($encntrId)
{
    try {
        $sql = "
            SELECT 
                c.event_cd,
                cv.display as event_display,
                c.result_val,
                TO_CHAR(FROM_TZ(CAST(c.event_end_dt_tm AS TIMESTAMP), 'GMT') 
                    AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as event_time
            FROM clinical_event c
            LEFT JOIN code_value cv ON c.event_cd = cv.code_value
            WHERE c.encntr_id = :encntr_id
            AND c.event_end_dt_tm IS NOT NULL
            ORDER BY c.event_end_dt_tm ASC
        ";

        $params = [':encntr_id' => $encntrId];
        $results = getMultipleRows($sql, $params);

        $clinicalEvents = [];
        foreach ($results as $row) {
            $clinicalEvents[] = [
                'event_cd' => $row['EVENT_CD'] ?? $row['event_cd'],
                'event_display' => $row['EVENT_DISPLAY'] ?? $row['event_display'],
                'result_val' => $row['RESULT_VAL'] ?? $row['result_val'],
                'event_time' => $row['EVENT_TIME'] ?? $row['event_time']
            ];
        }

        error_log("Retrieved " . count($clinicalEvents) . " clinical events for encounter $encntrId");
        return $clinicalEvents;

    } catch (Exception $e) {
        error_log("Failed to get clinical events for encounter $encntrId: " . $e->getMessage());
        throw $e;
    }
}

function getOrdersData($encntrId)
{
    try {
        // Multiple query attempts for orders table
        $orderQueries = [
            // Standard query with timezone conversion
            "
                SELECT 
                    o.order_id,
                    o.order_mnemonic,
                    o.order_detail_display_line as order_detail,
                    TO_CHAR(FROM_TZ(CAST(o.orig_order_dt_tm AS TIMESTAMP), 'GMT') 
                    AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as order_time
                FROM orders o
                WHERE o.encntr_id = :encntr_id
                AND o.orig_order_dt_tm IS NOT NULL
                ORDER BY o.orig_order_dt_tm ASC
            ",
            // Alternative query without timezone conversion
            "
                SELECT 
                    o.order_id,
                    o.order_mnemonic,
                    o.order_detail_display_line as order_detail,
                    TO_CHAR(o.orig_order_dt_tm, 'YYYY-MM-DD HH24:MI:SS') as order_time
                FROM orders o
                WHERE o.encntr_id = :encntr_id
                AND o.orig_order_dt_tm IS NOT NULL
                ORDER BY o.orig_order_dt_tm ASC
            ",
            // Simplified query
            "
                SELECT 
                    o.order_id,
                    o.order_mnemonic,
                    o.order_detail_display_line as order_detail,
                    o.orig_order_dt_tm as order_time
                FROM orders o
                WHERE o.encntr_id = :encntr_id
                AND o.orig_order_dt_tm IS NOT NULL
                ORDER BY o.orig_order_dt_tm ASC
            "
        ];

        $params = [':encntr_id' => $encntrId];
        $results = [];
        $queryUsed = '';

        // Try each query until one works
        foreach ($orderQueries as $index => $sql) {
            try {
                error_log("Trying orders query " . ($index + 1) . " for encounter $encntrId");
                $results = getMultipleRows($sql, $params);
                $queryUsed = "Query " . ($index + 1);
                break;
            } catch (Exception $e) {
                error_log("Orders query " . ($index + 1) . " failed: " . $e->getMessage());
                continue;
            }
        }

        $orders = [];
        foreach ($results as $row) {
            $orders[] = [
                'order_id' => $row['ORDER_ID'] ?? $row['order_id'],
                'order_mnemonic' => $row['ORDER_MNEMONIC'] ?? $row['order_mnemonic'],
                'order_detail' => $row['ORDER_DETAIL'] ?? $row['order_detail'],
                'order_time' => $row['ORDER_TIME'] ?? $row['order_time']
            ];
        }

        error_log("Retrieved " . count($orders) . " orders for encounter $encntrId using $queryUsed");
        return $orders;

    } catch (Exception $e) {
        error_log("Failed to get orders for encounter $encntrId: " . $e->getMessage());
        // Return empty array instead of throwing exception
        return [];
    }
}

function getLocationHistory($encntrId)
{
    try {
        $sql = "
            SELECT 
                elh.encntr_id,
                TO_CHAR(FROM_TZ(CAST(elh.beg_effective_dt_tm AS TIMESTAMP), 'GMT') 
                    AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as beg_effective_dt_tm,
                TO_CHAR(FROM_TZ(CAST(elh.end_effective_dt_tm AS TIMESTAMP), 'GMT') 
                    AT TIME ZONE 'Europe/London', 'YYYY-MM-DD HH24:MI:SS') as end_effective_dt_tm,
                elh.loc_nurse_unit_cd,
                cv_ward.display as ward_name,
                elh.med_service_cd,
                cv_service.display as medical_service,
                elh.encntr_type_cd,
                cv_type.display as encounter_type
            FROM encntr_loc_hist elh
            LEFT JOIN code_value cv_ward ON elh.loc_nurse_unit_cd = cv_ward.code_value
            LEFT JOIN code_value cv_service ON elh.med_service_cd = cv_service.code_value
            LEFT JOIN code_value cv_type ON elh.encntr_type_cd = cv_type.code_value
            WHERE elh.encntr_id = :encntr_id
            AND elh.active_ind = 1
            AND elh.beg_effective_dt_tm IS NOT NULL
            AND elh.end_effective_dt_tm IS NOT NULL
            ORDER BY elh.beg_effective_dt_tm ASC
        ";

        $params = [':encntr_id' => $encntrId];
        $results = getMultipleRows($sql, $params);

        $locations = [];
        foreach ($results as $row) {
            $locations[] = [
                'encntr_id' => $row['ENCNTR_ID'] ?? $row['encntr_id'],
                'beg_effective_dt_tm' => $row['BEG_EFFECTIVE_DT_TM'] ?? $row['beg_effective_dt_tm'],
                'end_effective_dt_tm' => $row['END_EFFECTIVE_DT_TM'] ?? $row['end_effective_dt_tm'],
                'loc_nurse_unit_cd' => $row['LOC_NURSE_UNIT_CD'] ?? $row['loc_nurse_unit_cd'],
                'ward_name' => $row['WARD_NAME'] ?? $row['ward_name'],
                'med_service_cd' => $row['MED_SERVICE_CD'] ?? $row['med_service_cd'],
                'medical_service' => $row['MEDICAL_SERVICE'] ?? $row['medical_service'],
                'encntr_type_cd' => $row['ENCNTR_TYPE_CD'] ?? $row['encntr_type_cd'],
                'encounter_type' => $row['ENCOUNTER_TYPE'] ?? $row['encounter_type']
            ];
        }

        error_log("Retrieved " . count($locations) . " location records for encounter $encntrId");
        return $locations;

    } catch (Exception $e) {
        error_log("Failed to get location history for encounter $encntrId: " . $e->getMessage());
        // Return empty array instead of throwing exception to prevent timeline failure
        return [];
    }
}
?>
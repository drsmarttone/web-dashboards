<?php
function clear_error_log()
{
    $log_file = ini_get('error_log');
    if ($log_file && file_exists($log_file)) {
        file_put_contents($log_file, '');
        error_log("Error log cleared at " . date('Y-m-d H:i:s'));
        return true;
    }
    return false;
}



function check_error_logging()
    {
        // Get current error log settings
        $error_log = ini_get('error_log');
        $log_errors = ini_get('log_errors');

        // If error logging is not configured, set default values
        if (!$log_errors || empty($error_log)) {
            ini_set('log_errors', '1');
            ini_set('error_log', 'c:/xampp/php/logs/php_error.log');

            // Create logs directory if it doesn't exist
            $log_dir = 'c:/xampp/php/logs';
            if (!is_dir($log_dir)) {
                mkdir($log_dir, 0777, true);
            }

            error_log("Error logging configured at " . date('Y-m-d H:i:s'));
            return true;
        }

        error_log("Error logging checked - Path: $error_log, Enabled: $log_errors");
        return true;
    }

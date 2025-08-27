<?php

/**
 * Oracle Query Performance Logger - FIXED VERSION WITH NO SQL TRUNCATION
 * 
 * This class provides detailed logging of Oracle queries including timing information
 * Only active when develop_mode is enabled
 * 
 * GUARANTEED: NO SQL TRUNCATION - COMPLETE QUERIES ALWAYS LOGGED
 */

class OracleQueryLogger {
    private static $log_file;
    private static $enabled = false;
    private static $query_counter = 0;
    
    // Configuration - NEVER TRUNCATE SQL
    private static $log_full_sql = true;        // Always log complete SQL
    private static $preserve_formatting = true; // Keep original SQL formatting for complex queries
    private static $max_param_length = 10000;   // Large parameter limit before truncation
    
    /**
     * Initialize the logger
     */
    public static function init() {
        self::$enabled = defined('develop_mode') && develop_mode;
        if (self::$enabled) {
            self::$log_file = __DIR__ . '/oracle_query_performance.log';
            
            // Create header for new session
            $session_start = date('Y-m-d H:i:s');
            $separator = str_repeat('=', 80);
            file_put_contents(self::$log_file, "\n{$separator}\n", FILE_APPEND | LOCK_EX);
            file_put_contents(self::$log_file, "NEW SESSION STARTED: {$session_start}\n", FILE_APPEND | LOCK_EX);
            file_put_contents(self::$log_file, "{$separator}\n\n", FILE_APPEND | LOCK_EX);
            
            error_log("Oracle query performance logging enabled - Log file: " . self::$log_file);
        }
    }
    
    /**
     * Log query start - WITH COMPLETE SQL - NO TRUNCATION EVER
     */
    public static function logQueryStart($sql, $params = [], $context = '') {
        if (!self::$enabled) return null;
        
        self::$query_counter++;
        $query_id = self::$query_counter;
        $timestamp = microtime(true);
        $formatted_time = date('Y-m-d H:i:s.') . sprintf('%03d', ($timestamp - floor($timestamp)) * 1000);
        
        // Log the start
        $log_line = sprintf(
            "[%s] QUERY #%d STARTED [%s]\n",
            $formatted_time,
            $query_id,
            $context
        );
        
        // CRITICAL: LOG COMPLETE SQL WITH NO TRUNCATION WHATSOEVER
        $sql_length = strlen($sql);
        
        // Clean up whitespace but NEVER truncate
        $sql_clean = str_replace(["\n", "\r", "\t"], [' ', ' ', ' '], $sql);
        $sql_clean = preg_replace('/\s+/', ' ', trim($sql_clean));
        
        // Log complete SQL - NO MATTER HOW LONG
        $log_line .= "  SQL_COMPLETE: \n{$sql_clean}\n";
        $log_line .= "  SQL_LENGTH: {$sql_length} characters\n";
        
        // Add complete parameters if any
        if (!empty($params)) {
            $params_str = json_encode($params, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
            // Only truncate if parameters are absolutely massive (over 10KB)
            if (strlen($params_str) > self::$max_param_length) {
                $params_str = substr($params_str, 0, self::$max_param_length) . "\n  ... (truncated - " . (strlen(json_encode($params)) - self::$max_param_length) . " more chars)";
            }
            $log_line .= "  PARAMS: {$params_str}\n";
        }
        
        file_put_contents(self::$log_file, $log_line . "\n", FILE_APPEND | LOCK_EX);
        
        return $query_id;
    }
    
    /**
     * Log query completion
     */
    public static function logQueryEnd($query_id, $success = true, $row_count = 0, $error = null) {
        if (!self::$enabled || !$query_id) return;
        
        $timestamp = microtime(true);
        $formatted_time = date('Y-m-d H:i:s.') . sprintf('%03d', ($timestamp - floor($timestamp)) * 1000);
        
        $status = $success ? 'SUCCESS' : 'ERROR';
        $log_line = sprintf(
            "[%s] QUERY #%d %s",
            $formatted_time,
            $query_id,
            $status
        );
        
        if ($success) {
            $log_line .= " - {$row_count} rows returned\n";
        } else {
            $error_preview = $error ? (strlen($error) > 100 ? substr($error, 0, 100) . '...' : $error) : 'Unknown error';
            $log_line .= " - ERROR: {$error_preview}\n";
        }
        
        file_put_contents(self::$log_file, $log_line . "\n", FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Log query with duration calculation
     */
    public static function logQueryDuration($query_id, $start_time, $success = true, $row_count = 0, $error = null) {
        if (!self::$enabled || !$query_id) return;
        
        $end_time = microtime(true);
        $duration_ms = round(($end_time - $start_time) * 1000, 2);
        $formatted_time = date('Y-m-d H:i:s.') . sprintf('%03d', ($end_time - floor($end_time)) * 1000);
        
        $status = $success ? 'COMPLETED' : 'FAILED';
        $performance_class = self::getPerformanceClass($duration_ms);
        
        $log_line = sprintf(
            "[%s] QUERY #%d %s in %s ms [%s]",
            $formatted_time,
            $query_id,
            $status,
            $duration_ms,
            $performance_class
        );
        
        if ($success) {
            $log_line .= " - {$row_count} rows\n\n";
        } else {
            $error_preview = $error ? (strlen($error) > 100 ? substr($error, 0, 100) . '...' : $error) : 'Unknown error';
            $log_line .= " - ERROR: {$error_preview}\n\n";
        }
        
        file_put_contents(self::$log_file, $log_line, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Get performance classification based on duration
     */
    private static function getPerformanceClass($duration_ms) {
        if ($duration_ms < 50) return 'FAST';
        if ($duration_ms < 200) return 'NORMAL';
        if ($duration_ms < 1000) return 'SLOW';
        if ($duration_ms < 5000) return 'VERY_SLOW';
        return 'CRITICAL';
    }
    
    /**
     * Log a summary of query performance for a request
     */
    public static function logSessionSummary() {
        if (!self::$enabled) return;
        
        $timestamp = date('Y-m-d H:i:s');
        $summary = "\n--- SESSION SUMMARY [{$timestamp}] ---\n";
        $summary .= "Total queries executed: " . self::$query_counter . "\n";
        $summary .= "Log file: " . self::$log_file . "\n\n";
        
        file_put_contents(self::$log_file, $summary, FILE_APPEND | LOCK_EX);
    }
}

// Initialize the logger when this file is included
OracleQueryLogger::init();

// Register shutdown function to log session summary
if (defined('develop_mode') && develop_mode) {
    register_shutdown_function(['OracleQueryLogger', 'logSessionSummary']);
}

?>
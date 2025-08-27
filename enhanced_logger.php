<?php
/**
 * Enhanced logging system with location tracking
 * Writes to debug_log table in ..\sqlite\logging.db
 */

class EnhancedLogger
{
    private static $instance = null;
    private $dbPath;
    private $pdo = null;

    private function __construct()
    {
        // Set the database path relative to current directory
        $this->dbPath = __DIR__ . '../sqlite/logging.db';
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }


    /**
     * Log a message with automatic location detection
     */
    public function log($message, $level = 'INFO', $includeStackTrace = false)
    {
        $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS);
        $caller = $trace[1] ?? []; // Skip log() itself

        $logData = [
            'message' => "[{$level}] {$message}",
            'file' => isset($caller['file']) ? basename($caller['file']) : null,
            'line' => $caller['line'] ?? null,
            'function' => $caller['function'] ?? null,
            'class' => $caller['class'] ?? null,
            'full_path' => $caller['file'] ?? null,
            'stack_trace' => null,
            'timestamp' => microtime(true)
        ];

        // Add stack trace if requested
        if ($includeStackTrace && count($trace) > 1) {
            $stackTrace = array_slice($trace, 1, 5); // Top 5 calls after log()
            $logData['stack_trace'] = json_encode($stackTrace, JSON_PRETTY_PRINT);
        }

        $this->writeToDatabase($logData);

        // Also write to PHP error log for immediate visibility
        $location = $logData['file'] . ':' . $logData['line'];
        error_log("[{$level}] [{$location}] {$message}");
    }

    /**
     * Write log data to SQLite database
     */
    private function writeToDatabase($logData)
    {
        if (!$this->pdo) {
            error_log("Enhanced Logger: Database not available");
            return false;
        }

        try {
            $sql = "INSERT INTO debug_log 
                    (message, file, line, function, class, full_path, stack_trace, timestamp) 
                    VALUES (:message, :file, :line, :function, :class, :full_path, :stack_trace, :timestamp)";

            $stmt = $this->pdo->prepare($sql);
            $stmt->execute($logData);

            return true;

        } catch (Exception $e) {
            error_log("Enhanced Logger Write Error: " . $e->getMessage());
            return false;
        }
    }

    /**
     * Get recent log entries
     */
    public function getRecentLogs($limit = 100, $level = null)
    {
        if (!$this->pdo) {
            return [];
        }

        try {
            $sql = "SELECT * FROM debug_log";
            $params = [];

            if ($level) {
                $sql .= " WHERE message LIKE :level";
                $params[':level'] = "[{$level}]%";
            }

            $sql .= " ORDER BY id DESC LIMIT :limit";

            $stmt = $this->pdo->prepare($sql);
            $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);

            if ($level) {
                $stmt->bindValue(':level', $params[':level'], PDO::PARAM_STR);
            }

            $stmt->execute();
            return $stmt->fetchAll(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            error_log("Enhanced Logger Read Error: " . $e->getMessage());
            return [];
        }
    }

    /**
     * Clear old log entries
     */
    public function clearOldLogs($olderThanDays = 30)
    {
        if (!$this->pdo) {
            return false;
        }

        try {
            $cutoffTime = microtime(true) - ($olderThanDays * 24 * 60 * 60);
            $sql = "DELETE FROM debug_log WHERE timestamp < :cutoff";
            $stmt = $this->pdo->prepare($sql);
            $stmt->execute([':cutoff' => $cutoffTime]);

            return $stmt->rowCount();

        } catch (Exception $e) {
            error_log("Enhanced Logger Clear Error: " . $e->getMessage());
            return false;
        }
    }
}

/**
 * Global helper functions for easy logging
 */

function enhancedLog($message, $level = 'INFO', $includeStackTrace = false)
{
    EnhancedLogger::getInstance()->log($message, $level, $includeStackTrace);
}

function logDebug($message, $includeStackTrace = false)
{
    enhancedLog($message, 'DEBUG', $includeStackTrace);
}

function logInfo($message, $includeStackTrace = false)
{
    enhancedLog($message, 'INFO', $includeStackTrace);
}

function logWarning($message, $includeStackTrace = false)
{
    enhancedLog($message, 'WARNING', $includeStackTrace);
}

function logError($message, $includeStackTrace = true)
{
    enhancedLog($message, 'ERROR', $includeStackTrace);
}

function logCritical($message, $includeStackTrace = true)
{
    enhancedLog($message, 'CRITICAL', $includeStackTrace);
}

/**
 * Get recent logs for debugging
 */
function getRecentLogs($limit = 100, $level = null)
{
    return EnhancedLogger::getInstance()->getRecentLogs($limit, $level);
}

/**
 * Clean up old logs
 */
function clearOldLogs($olderThanDays = 30)
{
    return EnhancedLogger::getInstance()->clearOldLogs($olderThanDays);
}

/**
 * Usage Examples:
 * 
 * logInfo("Database connection established");
 * logDebug("Processing user ID: 12345");
 * logWarning("Query took longer than expected");
 * logError("Failed to connect to database");
 * logCritical("System out of memory", true); // Include stack trace
 * 
 * // Custom levels
 * enhancedLog("Custom message", "TRACE");
 * enhancedLog("Performance issue", "PERF", true);
 * 
 * // View recent logs
 * $logs = getRecentLogs(50, 'ERROR'); // Last 50 error entries
 * 
 * // Clean up old logs
 * $deleted = clearOldLogs(7); // Delete logs older than 7 days
 */

?>
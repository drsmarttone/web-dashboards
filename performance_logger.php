<?php
/**
 * File: performance_logger.php
 * Performance monitoring and timing utilities for dashboard rendering
 * Logs detailed timing information to timer.log for performance analysis
 * UPDATED: Auto-clears log file at start of new session
 */
include_once 'enhanced_logger.php';

class PerformanceLogger
{
    private static $instance = null;
    private $timers = [];
    private $logFile = 'timer.log';
    private $sessionId;
    private $startTime;
    private $lastDeltaCheckpoint = null;

    private function __construct()
    {
        $this->sessionId = uniqid('dashboard_', true);
        $this->startTime = microtime(true);

        // FIXED: Clear log file at start of new session
        $this->clearLogFile();
        $this->logMessage("=== NEW DASHBOARD RENDER SESSION: {$this->sessionId} ===");
    }

    public static function getInstance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Start a timer for a specific operation
     */
    public function startTimer($name)
    {
        $this->timers[$name] = [
            'start' => microtime(true),
            'end' => null,
            'duration' => null
        ];
        $this->logMessage("TIMER START: $name");
    }

    /**
     * End a timer and calculate duration
     */
    public function endTimer($name)
    {
        if (!isset($this->timers[$name])) {
            $this->logMessage("WARNING: Timer '$name' was not started");
            return;
        }

        $this->timers[$name]['end'] = microtime(true);
        $this->timers[$name]['duration'] = $this->timers[$name]['end'] - $this->timers[$name]['start'];

        $duration = number_format($this->timers[$name]['duration'] * 1000, 2);
        $this->logMessage("TIMER END__: $name - Duration: {$duration}ms");
        logInfo("TIMER END__: $name -Duration: {$duration}ms");
        return $this->timers[$name]['duration'];
    }

    /**
     * Log a checkpoint with time since session start
     */
    public function checkpoint($message)
    {
        $elapsed = number_format((microtime(true) - $this->startTime) * 1000, 2);
        $this->logMessage("CHECKPOINT (+{$elapsed}ms): $message");
    }

    /**
     * Log memory usage
     */
    public function logMemory($context = '')
    {
        $memoryUsage = number_format(memory_get_usage() / 1024 / 1024, 2);
        $peakMemory = number_format(memory_get_peak_usage() / 1024 / 1024, 2);
        $this->logMessage("MEMORY{$context}: Current: {$memoryUsage}MB, Peak: {$peakMemory}MB");
    }

    /**
     * Log SQL query performance
     */
    public function logSQLQuery($sql, $duration, $rowCount = null)
    {
        $durationMs = number_format($duration * 1000, 2);
        $rowInfo = $rowCount !== null ? " ({$rowCount} rows)" : "";
        $sqlPreview = substr(preg_replace('/\s+/', ' ', trim($sql)), 0, 100) . '...';
        $this->logMessage("SQL ({$durationMs}ms{$rowInfo}): $sqlPreview");
    }

    /**
     * Log patient processing performance
     */
    public function logPatientProcessing($patientIndex, $totalPatients, $encntrId, $duration)
    {
        $durationMs = number_format($duration * 1000, 2);
        $progress = number_format(($patientIndex / $totalPatients) * 100, 1);
        $this->logMessage("PATIENT {$patientIndex}/{$totalPatients} ({$progress}%): ID={$encntrId} - {$durationMs}ms");
    }

    /**
     * Log column processing performance
     */
    public function logColumnProcessing($columnTitle, $duration, $success = true)
    {
        $durationMs = number_format($duration * 1000, 2);
        $status = $success ? 'OK' : 'ERROR';
        $this->logMessage("COLUMN [$status]: {$columnTitle} - {$durationMs}ms");
    }

    /**
     * Log bulk operation performance
     */
    public function logBulkOperation($operationType, $itemCount, $duration)
    {
        $durationMs = number_format($duration * 1000, 2);
        $avgMs = number_format(($duration / max($itemCount, 1)) * 1000, 2);
        $this->logMessage("BULK {$operationType}: {$itemCount} items in {$durationMs}ms (avg: {$avgMs}ms/item)");
    }

    /**
     * Log style processing performance
     */
    public function logStyleProcessing($styleType, $duration, $cacheHit = false)
    {
        $durationMs = number_format($duration * 1000, 2);
        $cacheInfo = $cacheHit ? ' [CACHE HIT]' : ' [PROCESSED]';
        $this->logMessage("STYLE{$cacheInfo}: {$styleType} - {$durationMs}ms");
    }

    /**
     * Log a delta checkpoint with time since last delta checkpoint - JM
     */
    public function checkpointDelta($message = '')
    {
        $now = microtime(true);

        if ($this->lastDeltaCheckpoint === null) {
            $this->lastDeltaCheckpoint = $now;
            $this->logMessage("CHECKPOINT DELTA (+0.00ms): $message");
            return;
        }

        $delta = number_format(($now - $this->lastDeltaCheckpoint) * 1000, 2);
        $this->lastDeltaCheckpoint = $now;

        $this->logMessage("CHECKPOINT DELTA (+{$delta}ms): $message");
    }

    /**
     * Generate summary report
     */
    public function generateSummary()
    {
        $totalDuration = microtime(true) - $this->startTime;
        $totalMs = number_format($totalDuration * 1000, 2);

        $this->logMessage("=== PERFORMANCE SUMMARY ===");
        $this->logMessage("Total Session Duration: {$totalMs}ms");
        $this->logMemory(' [FINAL]');

        // Timer summary
        if (!empty($this->timers)) {
            $this->logMessage("=== TIMER BREAKDOWN ===");
            foreach ($this->timers as $name => $timer) {
                if ($timer['duration'] !== null) {
                    $duration = number_format($timer['duration'] * 1000, 2);
                    $percentage = number_format(($timer['duration'] / $totalDuration) * 100, 1);
                    $this->logMessage("  {$name}: {$duration}ms ({$percentage}%)");
                }
            }
        }

        // Performance recommendations
        $this->generateRecommendations($totalDuration);

        $this->logMessage("=== END SESSION: {$this->sessionId} ===\n");
    }

    /**
     * Generate performance recommendations based on timing data
     */
    private function generateRecommendations($totalDuration)
    {
        $this->logMessage("=== PERFORMANCE RECOMMENDATIONS ===");

        if ($totalDuration > 5) {
            $this->logMessage("⚠️  SLOW: Total render time > 5 seconds - investigate database queries");
        } elseif ($totalDuration > 2) {
            $this->logMessage("⚠️  MODERATE: Total render time > 2 seconds - consider optimization");
        } else {
            $this->logMessage("✅ GOOD: Render time within acceptable range");
        }

        // Check individual timer performance
        foreach ($this->timers as $name => $timer) {
            if ($timer['duration'] !== null) {
                if (strpos($name, 'SQL') !== false && $timer['duration'] > 1) {
                    $this->logMessage("⚠️  SLOW SQL: '{$name}' took > 1 second");
                }
                if (strpos($name, 'Patient') !== false && $timer['duration'] > 0.5) {
                    $this->logMessage("⚠️  SLOW PATIENT: '{$name}' processing took > 500ms");
                }
                if (strpos($name, 'Style') !== false && $timer['duration'] > 0.1) {
                    $this->logMessage("⚠️  SLOW STYLE: '{$name}' processing took > 100ms");
                }
            }
        }

        $memoryPeak = memory_get_peak_usage() / 1024 / 1024;
        if ($memoryPeak > 128) {
            $this->logMessage("⚠️  HIGH MEMORY: Peak usage > 128MB - consider optimization");
        }
    }

    /**
     * Log message to timer.log file
     */



    // Usage examples:

    public function logMessage($message)
    {
        $timestamp = date('Y-m-d H:i:s.') . substr(microtime(), 2, 3);
        $logEntry = "[{$timestamp}] {$message}\n";
        @file_put_contents($this->logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }



    /**
     * Clear the timer log file (internal method)
     */
    private function clearLogFile()
    {
        if (file_exists($this->logFile)) {
            unlink($this->logFile);
        }
    }

    /**
     * Clear the timer log file (public method)
     */
    public function clearLog()
    {
        $this->clearLogFile();
        $this->logMessage("=== LOG CLEARED ===");
    }
}

/**
 * Helper functions for easy access
 */
function perfLog(string $message): void
{
    PerformanceLogger::getInstance()->logMessage($message);
}

function perfStart(string $label = '')
{
    // $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
    // $caller = isset($trace['class']) ? "{$trace['class']}::{$trace['function']}" : $trace['function'];
    // $name = $label ? "$caller - $label" : $caller;
    PerformanceLogger::getInstance()->startTimer($label);
}

function perfEnd(string $label = '')
{
    // $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
    // $caller = isset($trace['class']) ? "{$trace['class']}::{$trace['function']}" : $trace['function'];
    // $name = $label ? "$caller - $label" : $caller;

    return PerformanceLogger::getInstance()->endTimer($label);
}

function perfCheckpoint(string $message = '')
{
    // $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
    // $caller = isset($trace['class']) ? "{$trace['class']}::{$trace['function']}" : $trace['function'];
    // $label = $message ? "$caller: $message" : $caller;
    PerformanceLogger::getInstance()->checkpoint($message);
}

function perfDelta(string $message = '')
{
    // $trace = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 2)[1];
    // $caller = isset($trace['class']) ? "{$trace['class']}::{$trace['function']}" : $trace['function'];
    // $label = $message ? "$caller: $message" : $caller;
    PerformanceLogger::getInstance()->checkpointDelta($message);
}

function perfMemory($context = '')
{
    PerformanceLogger::getInstance()->logMemory($context);
}

function perfSQL($sql, $duration, $rowCount = null)
{
    PerformanceLogger::getInstance()->logSQLQuery($sql, $duration, $rowCount);
}

function perfPatient($patientIndex, $totalPatients, $encntrId, $duration)
{
    PerformanceLogger::getInstance()->logPatientProcessing($patientIndex, $totalPatients, $encntrId, $duration);
}

function perfColumn($columnTitle, $duration, $success = true)
{
    PerformanceLogger::getInstance()->logColumnProcessing($columnTitle, $duration, $success);
}

function perfBulk($operationType, $itemCount, $duration)
{
    PerformanceLogger::getInstance()->logBulkOperation($operationType, $itemCount, $duration);
}

function perfStyle($styleType, $duration, $cacheHit = false)
{
    PerformanceLogger::getInstance()->logStyleProcessing($styleType, $duration, $cacheHit);
}

function perfSummary()
{
    PerformanceLogger::getInstance()->generateSummary();
}

function perfClear()
{
    PerformanceLogger::getInstance()->clearLog();
}
?>
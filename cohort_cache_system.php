<?php
/**
 * Cohort Cache System
 * 
 * Intelligent caching system for Oracle cohort queries to dramatically reduce
 * repeated expensive database calls.
 */

class CohortCache {
    
    private static $memory_cache = [];
    private static $cache_enabled = true;
    private static $cache_dir;
    private static $default_ttl = 300; // 5 minutes
    
    public static function init() {
        if (!defined('CACHE_DIR')) {
            define('CACHE_DIR', __DIR__ . '/cache');
        }
        self::$cache_dir = CACHE_DIR;
        
        // Create cache directory if it doesn't exist
        if (!is_dir(self::$cache_dir)) {
            mkdir(self::$cache_dir, 0777, true);
        }
    }
    
    /**
     * Get cohort data with intelligent caching
     */
    public static function getCohort($sql, $params = [], $ttl = null) {
        self::init();
        
        if (!self::$cache_enabled) {
            error_log("COHORT CACHE: Cache disabled, executing query directly");
            return self::executeQuery($sql, $params);
        }
        
        $cache_key = self::generateCacheKey($sql, $params);
        $ttl = $ttl ?? self::$default_ttl;
        
        // Check memory cache first
        if (isset(self::$memory_cache[$cache_key])) {
            $cached_data = self::$memory_cache[$cache_key];
            if (time() < $cached_data['expires']) {
                error_log("COHORT CACHE: Memory cache HIT for key: " . substr($cache_key, 0, 20) . "...");
                return $cached_data['data'];
            } else {
                error_log("COHORT CACHE: Memory cache EXPIRED for key: " . substr($cache_key, 0, 20) . "...");
                unset(self::$memory_cache[$cache_key]);
            }
        }
        
        // Check disk cache
        $cache_file = self::$cache_dir . '/cohort_cache_' . $cache_key . '.cache';
        if (file_exists($cache_file)) {
            $cached_content = @unserialize(file_get_contents($cache_file));
            if (is_array($cached_content) && isset($cached_content['expires'], $cached_content['data'])) {
                if (time() < $cached_content['expires']) {
                    error_log("COHORT CACHE: Disk cache HIT for key: " . substr($cache_key, 0, 20) . "...");
                    
                    // Restore to memory cache
                    self::$memory_cache[$cache_key] = $cached_content;
                    
                    return $cached_content['data'];
                } else {
                    error_log("COHORT CACHE: Disk cache EXPIRED for key: " . substr($cache_key, 0, 20) . "...");
                    @unlink($cache_file);
                }
            }
        }
        
        // Cache miss - execute query
        error_log("COHORT CACHE: Cache MISS - executing query for key: " . substr($cache_key, 0, 20) . "...");
        $start_time = microtime(true);
        $result = self::executeQuery($sql, $params);
        $duration = (microtime(true) - $start_time) * 1000;
        
        if (!empty($result)) {
            // Cache the result
            $cache_data = [
                'data' => $result,
                'expires' => time() + $ttl,
                'created' => time(),
                'query_duration_ms' => $duration,
                'row_count' => count($result)
            ];
            
            // Store in memory
            self::$memory_cache[$cache_key] = $cache_data;
            
            // Store on disk
            file_put_contents($cache_file, serialize($cache_data));
            
            error_log("COHORT CACHE: Cached " . count($result) . " rows for " . $ttl . " seconds (query took {$duration}ms)");
        }
        
        return $result;
    }
    
    /**
     * Execute the actual Oracle query
     */
    private static function executeQuery($sql, $params) {
        // Use the existing oracle_utils function
        if (function_exists('getMultipleRowsOriginal')) {
            return getMultipleRowsOriginal($sql, $params, false);
        } else {
            // Fallback if the original function isn't available
            $conn = connectToOracle('dashboard');
            if (!$conn) return [];
            
            $stid = oci_parse($conn, $sql);
            if (!$stid) {
                disconnect(null, $conn);
                return [];
            }
            
            // Bind parameters
            foreach ($params as $key => $value) {
                $param_name = (strpos($key, ':') === 0) ? $key : ':' . $key;
                if (!oci_bind_by_name($stid, $param_name, $value)) {
                    disconnect($stid, $conn);
                    return [];
                }
            }
            
            if (!@oci_execute($stid)) {
                disconnect($stid, $conn);
                return [];
            }
            
            $rows = [];
            while ($row = oci_fetch_assoc($stid)) {
                foreach ($row as $k => $v) {
                    if ($v instanceof OCILob) {
                        $row[$k] = $v->load();
                    }
                }
                $rows[] = $row;
            }
            
            disconnect($stid, $conn);
            return $rows;
        }
    }
    
    /**
     * Generate a cache key from SQL and parameters
     */
    private static function generateCacheKey($sql, $params) {
        $normalized_sql = preg_replace('/\s+/', ' ', trim($sql));
        $key_data = $normalized_sql . '|' . serialize($params);
        return md5($key_data);
    }
    
    /**
     * Clear all cached data
     */
    public static function clearCache() {
        self::init();
        
        // Clear memory cache
        self::$memory_cache = [];
        error_log("COHORT CACHE: Memory cache cleared");
        
        // Clear disk cache
        $cache_files = glob(self::$cache_dir . '/cohort_cache_*.cache');
        $cleared_count = 0;
        foreach ($cache_files as $file) {
            if (unlink($file)) {
                $cleared_count++;
            }
        }
        
        error_log("COHORT CACHE: Cleared {$cleared_count} disk cache files");
        return $cleared_count;
    }
    
    /**
     * Enable or disable caching
     */
    public static function setEnabled($enabled) {
        self::$cache_enabled = (bool)$enabled;
        error_log("COHORT CACHE: Cache " . ($enabled ? "ENABLED" : "DISABLED"));
    }
    
    /**
     * Check if caching is enabled
     */
    public static function isEnabled() {
        return self::$cache_enabled;
    }
    
    /**
     * Get cache statistics
     */
    public static function getStats() {
        self::init();
        
        $memory_cached_queries = count(self::$memory_cache);
        
        $cache_files = glob(self::$cache_dir . '/cohort_cache_*.cache');
        $disk_cached_queries = 0;
        $total_size_bytes = 0;
        
        foreach ($cache_files as $file) {
            if (file_exists($file)) {
                $disk_cached_queries++;
                $total_size_bytes += filesize($file);
            }
        }
        
        return [
            'cache_enabled' => self::$cache_enabled,
            'memory_cached_queries' => $memory_cached_queries,
            'disk_cached_queries' => $disk_cached_queries,
            'total_cache_size_kb' => round($total_size_bytes / 1024, 2)
        ];
    }
    
    /**
     * Get detailed cache information
     */
    public static function getCacheDetails() {
        self::init();
        
        $details = [];
        
        // Memory cache details
        foreach (self::$memory_cache as $key => $data) {
            $details[] = [
                'type' => 'memory',
                'key' => substr($key, 0, 20) . '...',
                'full_key' => $key,
                'expires' => $data['expires'],
                'created' => $data['created'],
                'row_count' => $data['row_count'],
                'query_duration_ms' => $data['query_duration_ms'],
                'status' => time() < $data['expires'] ? 'valid' : 'expired'
            ];
        }
        
        // Disk cache details
        $cache_files = glob(self::$cache_dir . '/cohort_cache_*.cache');
        foreach ($cache_files as $file) {
            $cache_data = @unserialize(file_get_contents($file));
            if (is_array($cache_data)) {
                $key = str_replace(['cohort_cache_', '.cache'], '', basename($file));
                $details[] = [
                    'type' => 'disk',
                    'key' => substr($key, 0, 20) . '...',
                    'full_key' => $key,
                    'file' => $file,
                    'size_kb' => round(filesize($file) / 1024, 2),
                    'expires' => $cache_data['expires'] ?? 0,
                    'created' => $cache_data['created'] ?? 0,
                    'row_count' => $cache_data['row_count'] ?? 0,
                    'query_duration_ms' => $cache_data['query_duration_ms'] ?? 0,
                    'status' => time() < ($cache_data['expires'] ?? 0) ? 'valid' : 'expired'
                ];
            }
        }
        
        return $details;
    }
}

/**
 * Helper function to identify cohort queries
 */
function isCohortQuery($sql) {
    $sql_lower = strtolower(trim($sql));
    
    // Look for patterns that indicate this is a cohort query
    $cohort_patterns = [
        'from encounter',
        'join encounter',
        'from person',
        'join person',
        'select.*encntr_id.*from',
        'select.*person_id.*from',
        'loc_nurse_unit_cd',
        'nurse_unit_cd'
    ];
    
    foreach ($cohort_patterns as $pattern) {
        if (preg_match('/' . str_replace('.*', '.*?', $pattern) . '/i', $sql_lower)) {
            return true;
        }
    }
    
    return false;
}

/**
 * Build a CTE from cached cohort rows
 */
function buildCohortCTEFromRows($cohort_rows) {
    if (empty($cohort_rows)) {
        return "WITH cohort AS (SELECT NULL as encntr_id FROM dual WHERE 1=0)";
    }
    
    $cte_lines = [];
    foreach ($cohort_rows as $row) {
        $cols = [];
        foreach ($row as $col => $val) {
            $escaped = $val === null ? 'NULL' : "'" . str_replace("'", "''", (string)$val) . "'";
            $cols[] = "$escaped AS \"$col\"";
        }
        $cte_lines[] = 'SELECT ' . implode(', ', $cols) . ' FROM DUAL';
    }
    
    return "WITH cohort AS (\n    " . implode("\n    UNION ALL\n    ", $cte_lines) . "\n)";
}

// Initialize the cache system
CohortCache::init();

?>
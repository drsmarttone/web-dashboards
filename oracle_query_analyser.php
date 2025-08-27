<?php
/**
 * Oracle Query Performance Log Analyzer
 * 
 * This script analyzes the oracle_query_performance.log file and provides
 * useful statistics and insights about query performance
 */

// Only run in development mode
if (!defined('develop_mode') || !develop_mode) {
    echo "This analyzer only runs when develop_mode is enabled.\n";
    exit(1);
}

class QueryLogAnalyzer {
    private $log_file;
    private $queries = [];
    
    public function __construct($log_file = null) {
        $this->log_file = $log_file ?: __DIR__ . '/oracle_query_performance.log';
    }
    
    public function analyze() {
        if (!file_exists($this->log_file)) {
            echo "Log file not found: {$this->log_file}\n";
            return;
        }
        
        $this->parseLogFile();
        $this->generateReport();
    }
    
    private function parseLogFile() {
        $content = file_get_contents($this->log_file);
        $lines = explode("\n", $content);
        
        $current_query = null;
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // Match query start lines
            if (preg_match('/\[([\d\-: \.]+)\] QUERY #(\d+) STARTED \[([^\]]+)\]/', $line, $matches)) {
                $query_id = (int)$matches[2];
                $current_query = [
                    'id' => $query_id,
                    'context' => $matches[3],
                    'start_time' => $matches[1],
                    'duration_ms' => null,
                    'status' => 'started',
                    'row_count' => 0,
                    'error' => null,
                    'sql_preview' => null
                ];
                $this->queries[$query_id] = $current_query;
            }
            
            // Match SQL lines (now captures full SQL)
            elseif (preg_match('/^\s*SQL: (.+)$/', $line, $matches)) {
                if ($current_query) {
                    $this->queries[$current_query['id']]['sql_full'] = trim($matches[1]);
                    // Also create a preview for display
                    $sql_preview = strlen($matches[1]) > 150 ? substr($matches[1], 0, 150) . '...' : $matches[1];
                    $this->queries[$current_query['id']]['sql_preview'] = $sql_preview;
                }
            }
            
            // Match completion lines
            elseif (preg_match('/\[([\d\-: \.]+)\] QUERY #(\d+) COMPLETED in ([\d\.]+) ms \[([^\]]+)\] - (\d+) rows/', $line, $matches)) {
                $query_id = (int)$matches[2];
                if (isset($this->queries[$query_id])) {
                    $this->queries[$query_id]['duration_ms'] = (float)$matches[3];
                    $this->queries[$query_id]['performance_class'] = $matches[4];
                    $this->queries[$query_id]['row_count'] = (int)$matches[5];
                    $this->queries[$query_id]['status'] = 'completed';
                    $this->queries[$query_id]['end_time'] = $matches[1];
                }
            }
            
            // Match error lines
            elseif (preg_match('/\[([\d\-: \.]+)\] QUERY #(\d+) FAILED in ([\d\.]+) ms \[([^\]]+)\] - ERROR: (.+)$/', $line, $matches)) {
                $query_id = (int)$matches[2];
                if (isset($this->queries[$query_id])) {
                    $this->queries[$query_id]['duration_ms'] = (float)$matches[3];
                    $this->queries[$query_id]['performance_class'] = $matches[4];
                    $this->queries[$query_id]['error'] = $matches[5];
                    $this->queries[$query_id]['status'] = 'failed';
                    $this->queries[$query_id]['end_time'] = $matches[1];
                }
            }
        }
    }
    
    private function generateReport() {
        $total_queries = count($this->queries);
        $completed_queries = array_filter($this->queries, fn($q) => $q['status'] === 'completed');
        $failed_queries = array_filter($this->queries, fn($q) => $q['status'] === 'failed');
        $incomplete_queries = array_filter($this->queries, fn($q) => $q['status'] === 'started');
        
        echo "\n" . str_repeat("=", 80) . "\n";
        echo "ORACLE QUERY PERFORMANCE ANALYSIS REPORT\n";
        echo str_repeat("=", 80) . "\n\n";
        
        // Overall Statistics
        echo "📊 OVERALL STATISTICS\n";
        echo str_repeat("-", 40) . "\n";
        echo sprintf("Total queries logged: %d\n", $total_queries);
        echo sprintf("Completed successfully: %d (%.1f%%)\n", 
            count($completed_queries), 
            $total_queries > 0 ? (count($completed_queries) / $total_queries * 100) : 0
        );
        echo sprintf("Failed queries: %d (%.1f%%)\n", 
            count($failed_queries), 
            $total_queries > 0 ? (count($failed_queries) / $total_queries * 100) : 0
        );
        echo sprintf("Incomplete/timed out: %d (%.1f%%)\n\n", 
            count($incomplete_queries), 
            $total_queries > 0 ? (count($incomplete_queries) / $total_queries * 100) : 0
        );
        
        if (!empty($completed_queries)) {
            // Performance Statistics
            $durations = array_column($completed_queries, 'duration_ms');
            $total_time = array_sum($durations);
            $avg_time = $total_time / count($durations);
            $min_time = min($durations);
            $max_time = max($durations);
            sort($durations);
            $median_time = $durations[intval(count($durations) / 2)];
            
            echo "⏱️ PERFORMANCE STATISTICS (Completed Queries)\n";
            echo str_repeat("-", 40) . "\n";
            echo sprintf("Total execution time: %.2f ms (%.2f seconds)\n", $total_time, $total_time / 1000);
            echo sprintf("Average query time: %.2f ms\n", $avg_time);
            echo sprintf("Median query time: %.2f ms\n", $median_time);
            echo sprintf("Fastest query: %.2f ms\n", $min_time);
            echo sprintf("Slowest query: %.2f ms\n\n", $max_time);
            
            // Performance Categories
            $performance_categories = [];
            foreach ($completed_queries as $query) {
                $cat = $query['performance_class'] ?? 'UNKNOWN';
                $performance_categories[$cat] = ($performance_categories[$cat] ?? 0) + 1;
            }
            
            echo "🎯 PERFORMANCE CATEGORIES\n";
            echo str_repeat("-", 40) . "\n";
            foreach ($performance_categories as $category => $count) {
                $percentage = ($count / count($completed_queries)) * 100;
                echo sprintf("%-12s: %3d queries (%.1f%%)\n", $category, $count, $percentage);
            }
            echo "\n";
        }
        
        // SQL Analysis
        if (!empty($completed_queries)) {
            echo "🔍 SQL PATTERN ANALYSIS\n";
            echo str_repeat("-", 40) . "\n";
            
            $sql_patterns = [];
            foreach ($completed_queries as $query) {
                if (!empty($query['sql_full'])) {
                    // Extract main SQL operation
                    $sql = strtoupper(trim($query['sql_full']));
                    if (preg_match('/^(SELECT|INSERT|UPDATE|DELETE|WITH)/', $sql, $matches)) {
                        $operation = $matches[1];
                    } else {
                        $operation = 'OTHER';
                    }
                    
                    // Count table references
                    $table_count = substr_count($sql, ' FROM ') + substr_count($sql, ' JOIN ');
                    
                    // Check for common patterns
                    $has_where = strpos($sql, ' WHERE ') !== false;
                    $has_order = strpos($sql, ' ORDER BY ') !== false;
                    $has_group = strpos($sql, ' GROUP BY ') !== false;
                    $has_subquery = strpos($sql, '(SELECT') !== false;
                    $has_cte = strpos($sql, 'WITH ') === 0;
                    
                    $pattern_key = $operation . 
                        ($has_cte ? '_CTE' : '') .
                        ($table_count > 1 ? '_MULTI_TABLE' : '_SINGLE_TABLE') .
                        ($has_subquery ? '_SUBQUERY' : '') .
                        ($has_group ? '_GROUP' : '') .
                        ($has_order ? '_ORDER' : '');
                    
                    if (!isset($sql_patterns[$pattern_key])) {
                        $sql_patterns[$pattern_key] = [
                            'count' => 0,
                            'total_time' => 0,
                            'avg_time' => 0,
                            'example_sql' => $query['sql_preview'] ?? substr($query['sql_full'], 0, 100) . '...'
                        ];
                    }
                    
                    $sql_patterns[$pattern_key]['count']++;
                    $sql_patterns[$pattern_key]['total_time'] += $query['duration_ms'];
                    $sql_patterns[$pattern_key]['avg_time'] = $sql_patterns[$pattern_key]['total_time'] / $sql_patterns[$pattern_key]['count'];
                }
            }
            
            // Sort by average time descending
            uasort($sql_patterns, fn($a, $b) => $b['avg_time'] <=> $a['avg_time']);
            
            foreach ($sql_patterns as $pattern => $stats) {
                echo sprintf("%-25s: %3d queries, %.2f ms avg\n", $pattern, $stats['count'], $stats['avg_time']);
            }
            echo "\n";
        }
        $contexts = [];
        foreach ($this->queries as $query) {
            $context = $query['context'] ?? 'unknown';
            if (!isset($contexts[$context])) {
                $contexts[$context] = ['count' => 0, 'total_time' => 0, 'errors' => 0];
            }
            $contexts[$context]['count']++;
            if ($query['duration_ms']) {
                $contexts[$context]['total_time'] += $query['duration_ms'];
            }
            if ($query['status'] === 'failed') {
                $contexts[$context]['errors']++;
            }
        }
        
        echo "📝 CONTEXT ANALYSIS\n";
        echo str_repeat("-", 40) . "\n";
        foreach ($contexts as $context => $stats) {
            $avg_time = $stats['count'] > 0 ? ($stats['total_time'] / $stats['count']) : 0;
            $error_rate = $stats['count'] > 0 ? ($stats['errors'] / $stats['count'] * 100) : 0;
            echo sprintf("%-25s: %3d queries, %.2f ms avg, %.1f%% errors\n", 
                $context, $stats['count'], $avg_time, $error_rate);
        }
        echo "\n";
        
        // Slowest Queries
        if (!empty($completed_queries)) {
            $slowest = $completed_queries;
            usort($slowest, fn($a, $b) => $b['duration_ms'] <=> $a['duration_ms']);
            $slowest = array_slice($slowest, 0, 5);
            
            echo "🐌 SLOWEST QUERIES (Top 5)\n";
            echo str_repeat("-", 40) . "\n";
            foreach ($slowest as $i => $query) {
                echo sprintf("%d. Query #%d [%s] - %.2f ms (%s)\n", 
                    $i + 1, 
                    $query['id'], 
                    $query['context'], 
                    $query['duration_ms'], 
                    $query['performance_class']
                );
                if ($query['sql_full']) {
                    // Show full SQL for slowest queries
                    echo "   FULL SQL: " . $query['sql_full'] . "\n";
                } elseif ($query['sql_preview']) {
                    echo "   SQL: " . $query['sql_preview'] . "\n";
                }
                echo "\n";
            }
        }
        
        // Failed Queries
        if (!empty($failed_queries)) {
            echo "❌ FAILED QUERIES\n";
            echo str_repeat("-", 40) . "\n";
            foreach ($failed_queries as $query) {
                echo sprintf("Query #%d [%s] - %s\n", 
                    $query['id'], 
                    $query['context'], 
                    $query['error'] ?? 'Unknown error'
                );
                if ($query['sql_full']) {
                    // Show full SQL for failed queries to help debugging
                    echo "   FULL SQL: " . $query['sql_full'] . "\n";
                } elseif ($query['sql_preview']) {
                    echo "   SQL: " . $query['sql_preview'] . "\n";
                }
                echo "\n";
            }
        }
        
        // Recommendations
        echo "💡 RECOMMENDATIONS\n";
        echo str_repeat("-", 40) . "\n";
        
        if (!empty($completed_queries)) {
            $slow_queries = array_filter($completed_queries, fn($q) => $q['duration_ms'] > 1000);
            if (!empty($slow_queries)) {
                echo sprintf("• %d queries took longer than 1 second - consider optimization\n", count($slow_queries));
            }
            
            $very_slow_queries = array_filter($completed_queries, fn($q) => $q['duration_ms'] > 5000);
            if (!empty($very_slow_queries)) {
                echo sprintf("• %d queries took longer than 5 seconds - urgent optimization needed\n", count($very_slow_queries));
            }
            
            if ($avg_time > 500) {
                echo "• Average query time is high - review indexing and query patterns\n";
            }
        }
        
        if (!empty($failed_queries)) {
            echo sprintf("• %d queries failed - check error patterns above\n", count($failed_queries));
        }
        
        if (!empty($incomplete_queries)) {
            echo sprintf("• %d queries were incomplete - check for timeouts or connection issues\n", count($incomplete_queries));
        }
        
        if (empty($this->queries)) {
            echo "• No queries found in log - enable develop_mode and run some operations\n";
        }
        
        echo "\n📁 Log file location: {$this->log_file}\n";
        echo "📊 Analysis completed at: " . date('Y-m-d H:i:s') . "\n\n";
    }
}

// CLI usage
if (php_sapi_name() === 'cli') {
    $log_file = $argv[1] ?? null;
    $analyzer = new QueryLogAnalyzer($log_file);
    $analyzer->analyze();
}

// Web usage - add this to your psd.php or create a separate analysis page
if (isset($_GET['analyze_query_log']) && defined('develop_mode') && develop_mode) {
    echo "<h2>🔍 Oracle Query Performance Analysis</h2>";
    echo "<p><a href='?' onclick='history.back(); return false;'>← Back to Dashboard</a></p>";
    
    echo "<pre style='background: #f5f5f5; padding: 15px; border-radius: 5px; overflow-x: auto; font-family: monospace; font-size: 12px;'>";
    
    $analyzer = new QueryLogAnalyzer();
    ob_start();
    $analyzer->analyze();
    $output = ob_get_clean();
    
    echo htmlspecialchars($output);
    echo "</pre>";
    
    echo "<div style='margin-top: 20px; padding: 10px; background: #e8f4f8; border-radius: 5px;'>";
    echo "<strong>💡 Quick Actions:</strong><br>";
    echo "<a href='?view_query_log' target='_blank'>View Raw Log</a> | ";
    echo "<a href='?clear_query_log' onclick='return confirm(\"Clear the log file?\")'>Clear Log</a> | ";
    echo "<a href='?analyze_query_log' onclick='window.location.reload()'>Refresh Analysis</a>";
    echo "</div>";
    
    exit;
}

?>
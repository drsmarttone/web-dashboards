<?php
/**
 * Cache Management Interface - Fixed Version
 * 
 * This should replace the existing cache_management_interface.php
 * Access via ?cache_manager to view and manage the cohort cache
 */

if (isset($_GET['cache_manager']) && defined('develop_mode') && develop_mode) {
    
    // Include required files
    if (file_exists(__DIR__ . '/cohort_cache_system.php')) {
        require_once __DIR__ . '/cohort_cache_system.php';
    }
    
    // Handle cache actions
    if (isset($_POST['action'])) {
        switch ($_POST['action']) {
            case 'clear_cache':
                if (class_exists('CohortCache')) {
                    $cleared = CohortCache::clearCache();
                    $message = "✅ Cleared {$cleared} cached queries successfully";
                } else {
                    $message = "❌ Cache system not available";
                }
                break;
                
            case 'disable_cache':
                if (class_exists('CohortCache')) {
                    CohortCache::setEnabled(false);
                    $message = "⚠️ Cohort cache disabled";
                } else {
                    $message = "❌ Cache system not available";
                }
                break;
                
            case 'enable_cache':
                if (class_exists('CohortCache')) {
                    CohortCache::setEnabled(true);
                    $message = "✅ Cohort cache enabled";
                } else {
                    $message = "❌ Cache system not available";
                }
                break;
        }
    }
    
    echo "<h2>🗄️ Cohort Cache Management</h2>";
    echo "<p><a href='?' onclick='history.back(); return false;'>← Back to Dashboard</a></p>";
    
    if (isset($message)) {
        echo "<div style='background: #e8f4f8; padding: 10px; margin: 10px 0; border-radius: 5px;'>";
        echo "<strong>{$message}</strong>";
        echo "</div>";
    }
    
    // Get cache statistics
    if (class_exists('CohortCache')) {
        $stats = CohortCache::getStats();
        
        echo "<div style='background: #f8f9fa; padding: 15px; margin: 10px 0; border-radius: 5px;'>";
        echo "<h3>📊 Cache Statistics</h3>";
        echo "<table style='width: 100%; border-collapse: collapse;'>";
        echo "<tr><th style='text-align: left; padding: 8px; border-bottom: 1px solid #ddd;'>Metric</th>";
        echo "<th style='text-align: left; padding: 8px; border-bottom: 1px solid #ddd;'>Value</th></tr>";
        
        echo "<tr><td style='padding: 8px; border-bottom: 1px solid #eee;'>Cache Status</td>";
        echo "<td style='padding: 8px; border-bottom: 1px solid #eee;'>";
        echo $stats['cache_enabled'] ? '<span style="color: green;">✅ Enabled</span>' : '<span style="color: red;">❌ Disabled</span>';
        echo "</td></tr>";
        
        echo "<tr><td style='padding: 8px; border-bottom: 1px solid #eee;'>Memory Cached Queries</td>";
        echo "<td style='padding: 8px; border-bottom: 1px solid #eee;'>" . $stats['memory_cached_queries'] . "</td></tr>";
        
        echo "<tr><td style='padding: 8px; border-bottom: 1px solid #eee;'>Disk Cached Queries</td>";
        echo "<td style='padding: 8px; border-bottom: 1px solid #eee;'>" . $stats['disk_cached_queries'] . "</td></tr>";
        
        echo "<tr><td style='padding: 8px; border-bottom: 1px solid #eee;'>Total Cache Size</td>";
        echo "<td style='padding: 8px; border-bottom: 1px solid #eee;'>" . $stats['total_cache_size_kb'] . " KB</td></tr>";
        
        echo "</table>";
        echo "</div>";
        
        // Detailed cache information
        $details = CohortCache::getCacheDetails();
        if (!empty($details)) {
            echo "<div style='background: #f8f9fa; padding: 15px; margin: 10px 0; border-radius: 5px;'>";
            echo "<h3>🔍 Cache Details</h3>";
            echo "<table style='width: 100%; border-collapse: collapse; font-size: 12px;'>";
            echo "<tr>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Type</th>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Key</th>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Rows</th>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Query Time</th>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Expires</th>";
            echo "<th style='text-align: left; padding: 5px; border-bottom: 1px solid #ddd;'>Status</th>";
            echo "</tr>";
            
            foreach ($details as $detail) {
                $status_color = $detail['status'] === 'valid' ? 'green' : 'red';
                $expires_in = $detail['expires'] - time();
                $expires_text = $expires_in > 0 ? "in " . round($expires_in / 60, 1) . "m" : "expired";
                
                echo "<tr>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee;'>" . strtoupper($detail['type']) . "</td>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee; font-family: monospace;'>" . htmlspecialchars($detail['key']) . "</td>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee;'>" . $detail['row_count'] . "</td>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee;'>" . round($detail['query_duration_ms']) . "ms</td>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee;'>{$expires_text}</td>";
                echo "<td style='padding: 5px; border-bottom: 1px solid #eee;'><span style='color: {$status_color};'>" . strtoupper($detail['status']) . "</span></td>";
                echo "</tr>";
            }
            echo "</table>";
            echo "</div>";
        }
        
        // Cache actions
        echo "<div style='background: #fff3cd; padding: 15px; margin: 10px 0; border-radius: 5px;'>";
        echo "<h3>⚙️ Cache Actions</h3>";
        echo "<form method='post' style='display: inline-block; margin-right: 10px;'>";
        echo "<input type='hidden' name='action' value='clear_cache'>";
        echo "<button type='submit' onclick='return confirm(\"Clear all cached cohort queries?\")' style='background: #dc3545; color: white; border: none; padding: 8px 15px; border-radius: 3px; cursor: pointer;'>🗑️ Clear All Cache</button>";
        echo "</form>";
        
        if ($stats['cache_enabled']) {
            echo "<form method='post' style='display: inline-block; margin-right: 10px;'>";
            echo "<input type='hidden' name='action' value='disable_cache'>";
            echo "<button type='submit' style='background: #ffc107; color: black; border: none; padding: 8px 15px; border-radius: 3px; cursor: pointer;'>⏸️ Disable Cache</button>";
            echo "</form>";
        } else {
            echo "<form method='post' style='display: inline-block; margin-right: 10px;'>";
            echo "<input type='hidden' name='action' value='enable_cache'>";
            echo "<button type='submit' style='background: #28a745; color: white; border: none; padding: 8px 15px; border-radius: 3px; cursor: pointer;'>▶️ Enable Cache</button>";
            echo "</form>";
        }
        echo "</div>";
        
    } else {
        echo "<div style='background: #f8d7da; padding: 15px; margin: 10px 0; border-radius: 5px; color: #721c24;'>";
        echo "<h3>❌ Cache System Not Available</h3>";
        echo "<p>The cohort cache system is not loaded. Make sure you have:</p>";
        echo "<ul>";
        echo "<li>Created <code>cohort_cache_system.php</code> with the CohortCache class</li>";
        echo "<li>Updated <code>oracle_utils.php</code> to include the cache integration</li>";
        echo "<li>Reloaded the page</li>";
        echo "</ul>";
        echo "<p><strong>Debug Info:</strong></p>";
        echo "<ul>";
        echo "<li>cohort_cache_system.php exists: " . (file_exists(__DIR__ . '/cohort_cache_system.php') ? '✅ Yes' : '❌ No') . "</li>";
        echo "<li>CohortCache class exists: " . (class_exists('CohortCache') ? '✅ Yes' : '❌ No') . "</li>";
        echo "</ul>";
        echo "</div>";
    }
    
    // Performance impact explanation
    echo "<div style='background: #e8f4f8; padding: 15px; margin: 10px 0; border-radius: 5px;'>";
    echo "<h3>🚀 Performance Impact</h3>";
    echo "<p><strong>Without caching:</strong> Your log shows the same cohort query running 15+ times per page load, each taking 2-10 seconds.</p>";
    echo "<p><strong>With caching:</strong> The expensive cohort query runs once and gets cached. Subsequent queries use the cached result, reducing load time from ~45 seconds to ~5 seconds.</p>";
    
    echo "<h4>📈 Expected Improvements:</h4>";
    echo "<ul>";
    echo "<li><strong>First page load:</strong> Same speed (cache miss)</li>";
    echo "<li><strong>Subsequent loads:</strong> 80-90% faster</li>";
    echo "<li><strong>Dashboard refreshes:</strong> Near-instant if within cache TTL</li>";
    echo "<li><strong>Database load:</strong> Massively reduced</li>";
    echo "</ul>";
    echo "</div>";
    
    // Quick links
    echo "<div style='text-align: center; margin: 20px 0; padding: 15px; background: #f8f9fa; border-radius: 5px;'>";
    echo "<h3>🔗 Quick Links</h3>";
    echo "<a href='?view_query_log' target='_blank' style='background: #007bff; color: white; padding: 8px 15px; text-decoration: none; border-radius: 3px; margin: 5px;'>📋 View Query Log</a>";
    echo "<a href='?analyze_query_log' target='_blank' style='background: #28a745; color: white; padding: 8px 15px; text-decoration: none; border-radius: 3px; margin: 5px;'>📊 Analyze Performance</a>";
    echo "<a href='?view_sql_details' target='_blank' style='background: #17a2b8; color: white; padding: 8px 15px; text-decoration: none; border-radius: 3px; margin: 5px;'>🔍 Detailed SQL View</a>";
    echo "<a href='?test_placeholders' target='_blank' style='background: #6f42c1; color: white; padding: 8px 15px; text-decoration: none; border-radius: 3px; margin: 5px;'>🧪 Test Placeholders</a>";
    echo "</div>";
    
    echo "<script>
    // Auto-refresh every 30 seconds to show updated stats
    setTimeout(function() {
        window.location.reload();
    }, 30000);
    </script>";
    
    exit;
}
?>
<?php
/**
 * Migration Script for Required Parameters
 * Run this once to add the required_parameters field and populate existing segments
 * 
 * Save as 'migrate_required_parameters.php' and run via browser or command line
 */

ini_set('log_errors', 1);
ini_set('error_log', __DIR__ . '/migration.log');
error_reporting(E_ALL);

// Include required files
include_once 'sqlite_utils.php';

/**
 * Extract required parameters from SQL segment
 * Finds all references to cohort parameters (prefixed with 'a.')
 */
function extractRequiredParameters($sql) {
    if (empty($sql)) {
        return '';
    }
    
    $parameters = [];
    
    // Pattern to match a.parameter_name (word characters, numbers, underscores)
    // This will match: a.arrive_dt_tm, a.person_id, a.encntr_id, etc.
    preg_match_all('/\ba\.([a-zA-Z_][a-zA-Z0-9_]*)\b/', $sql, $matches);
    
    if (!empty($matches[1])) {
        // Get unique parameter names and sort them
        $unique_params = array_unique($matches[1]);
        sort($unique_params);
        $parameters = $unique_params;
    }
    
    return implode(',', $parameters);
}

function migrateRequiredParameters() {
    echo "<h2>🔄 Migration: Adding required_parameters Field</h2>";
    
    try {
        $pdo = connectToSQLite();
        
        // Step 1: Check if column already exists
        $columns_result = $pdo->query("PRAGMA table_info(sql_segments)");
        $columns = $columns_result->fetchAll(PDO::FETCH_ASSOC);
        
        $has_required_params_column = false;
        foreach ($columns as $column) {
            if ($column['name'] === 'required_parameters') {
                $has_required_params_column = true;
                break;
            }
        }
        
        // Step 2: Add column if it doesn't exist
        if (!$has_required_params_column) {
            echo "<div style='background-color: #fff3cd; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
            echo "📝 Adding required_parameters column to sql_segments table...";
            echo "</div>";
            
            $pdo->exec("ALTER TABLE sql_segments ADD COLUMN required_parameters TEXT DEFAULT ''");
            echo "<div style='background-color: #d4edda; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
            echo "✅ Column added successfully!";
            echo "</div>";
        } else {
            echo "<div style='background-color: #d1ecf1; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
            echo "ℹ️ Column required_parameters already exists.";
            echo "</div>";
        }
        
        // Step 3: Get all existing segments
        $sql = "SELECT id, title, segment_value_expr, segment_dt_expr, required_parameters FROM sql_segments";
        $segments = getMultipleRowsSQLite($sql, []);
        
        if (empty($segments)) {
            echo "<div style='background-color: #fff3cd; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
            echo "⚠️ No segments found to migrate.";
            echo "</div>";
            return;
        }
        
        echo "<div style='background-color: #e3f2fd; padding: 10px; border-radius: 4px; margin: 10px 0;'>";
        echo "🔍 Found " . count($segments) . " segments to analyze...";
        echo "</div>";
        
        // Step 4: Update each segment
        $updated_count = 0;
        $no_change_count = 0;
        
        foreach ($segments as $segment) {
            $segment_id = $segment['id'];
            $title = $segment['title'];
            $current_params = $segment['required_parameters'] ?? '';
            
            // Extract parameters from both expressions
            $params_from_value = extractRequiredParameters($segment['segment_value_expr']);
            $params_from_dt = extractRequiredParameters($segment['segment_dt_expr']);
            
            // Combine and deduplicate
            $all_params = array_merge(
                explode(',', $params_from_value),
                explode(',', $params_from_dt)
            );
            $all_params = array_filter($all_params); // Remove empty values
            $all_params = array_unique($all_params);
            sort($all_params);
            $new_params = implode(',', $all_params);
            
            // Update if different from current
            if ($new_params !== $current_params) {
                $update_sql = "UPDATE sql_segments SET required_parameters = ? WHERE id = ?";
                $result = executeSQLite($update_sql, [$new_params, $segment_id]);
                
                if ($result) {
                    echo "<div style='background-color: #d4edda; padding: 8px; border-radius: 4px; margin: 5px 0; font-size: 14px;'>";
                    echo "✅ <strong>" . htmlspecialchars($title) . "</strong><br>";
                    echo "Previous: " . ($current_params ? htmlspecialchars($current_params) : '<em>empty</em>') . "<br>";
                    echo "Updated: " . ($new_params ? htmlspecialchars($new_params) : '<em>empty</em>');
                    echo "</div>";
                    $updated_count++;
                } else {
                    echo "<div style='background-color: #f8d7da; padding: 8px; border-radius: 4px; margin: 5px 0; font-size: 14px;'>";
                    echo "❌ Failed to update: " . htmlspecialchars($title);
                    echo "</div>";
                }
            } else {
                $no_change_count++;
            }
        }
        
        // Step 5: Summary
        echo "<div style='background-color: #e8f5e8; padding: 15px; border-radius: 4px; margin: 20px 0; border-left: 4px solid #28a745;'>";
        echo "<h3>📊 Migration Summary</h3>";
        echo "<ul>";
        echo "<li><strong>Total segments:</strong> " . count($segments) . "</li>";
        echo "<li><strong>Updated segments:</strong> " . $updated_count . "</li>";
        echo "<li><strong>No changes needed:</strong> " . $no_change_count . "</li>";
        echo "</ul>";
        echo "</div>";
        
        // Step 6: Show some examples
        if ($updated_count > 0) {
            echo "<h3>🔍 Examples of Parameter Detection</h3>";
            
            $example_sql = "SELECT id, title, segment_value_expr, required_parameters 
                           FROM sql_segments 
                           WHERE required_parameters != '' 
                           LIMIT 3";
            $examples = getMultipleRowsSQLite($example_sql, []);
            
            foreach ($examples as $example) {
                echo "<div style='background-color: #f8f9fa; padding: 10px; border-radius: 4px; margin: 10px 0; border: 1px solid #dee2e6;'>";
                echo "<h4>" . htmlspecialchars($example['title']) . "</h4>";
                echo "<p><strong>Parameters:</strong> " . htmlspecialchars($example['required_parameters']) . "</p>";
                echo "<p><strong>SQL Preview:</strong></p>";
                echo "<code style='display: block; background: #e9ecef; padding: 5px; font-size: 12px;'>";
                echo htmlspecialchars(substr($example['segment_value_expr'], 0, 200));
                if (strlen($example['segment_value_expr']) > 200) echo "...";
                echo "</code>";
                echo "</div>";
            }
        }
        
        echo "<div style='background-color: #d4edda; padding: 15px; border-radius: 4px; margin: 20px 0;'>";
        echo "🎉 <strong>Migration completed successfully!</strong><br>";
        echo "The sql_segments table now has the required_parameters field populated.";
        echo "</div>";
        
    } catch (Exception $e) {
        echo "<div style='background-color: #f8d7da; padding: 15px; border-radius: 4px; margin: 20px 0;'>";
        echo "❌ <strong>Migration failed:</strong> " . htmlspecialchars($e->getMessage());
        echo "</div>";
        error_log("Migration error: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Required Parameters Migration</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; background-color: #f5f5f5; }
        .container { max-width: 1000px; margin: 0 auto; background: white; padding: 20px; border-radius: 8px; box-shadow: 0 2px 4px rgba(0,0,0,0.1); }
        h1, h2, h3 { color: #333; }
        code { background-color: #f8f9fa; padding: 2px 4px; border-radius: 3px; font-family: 'Courier New', monospace; }
    </style>
</head>
<body>
    <div class="container">
        <h1>🔧 SQL Segments Migration Tool</h1>
        <p>This tool adds the <code>required_parameters</code> field to existing SQL segments and populates it with detected cohort parameters.</p>
        
        <div style="background-color: #e3f2fd; padding: 15px; border-radius: 4px; margin: 15px 0; border-left: 4px solid #2196f3;">
            <h3>What this migration does:</h3>
            <ul>
                <li>Adds <code>required_parameters</code> column to <code>sql_segments</code> table if it doesn't exist</li>
                <li>Scans all existing segments for cohort parameters (prefixed with <code>a.</code>)</li>
                <li>Updates the <code>required_parameters</code> field with detected parameters</li>
                <li>Shows a summary of changes made</li>
            </ul>
            
            <h4>Examples of detected parameters:</h4>
            <ul>
                <li><code>a.arrive_dt_tm</code> → <strong>arrive_dt_tm</strong></li>
                <li><code>a.person_id</code> → <strong>person_id</strong></li>
                <li><code>a.encntr_id</code> → <strong>encntr_id</strong></li>
            </ul>
        </div>
        
        <?php migrateRequiredParameters(); ?>
        
        <div style="margin-top: 30px; text-align: center;">
            <a href="sql_segment_designer.php" style="background-color: #007bff; color: white; padding: 10px 20px; text-decoration: none; border-radius: 4px;">
                🔧 Return to SQL Segment Designer
            </a>
        </div>
    </div>
</body>
</html>
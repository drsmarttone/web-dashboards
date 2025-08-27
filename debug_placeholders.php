<?php
// debug_placeholders.php - Test SQLite database and placeholder resolution

header('Content-Type: text/html; charset=UTF-8');

echo "<h2>Debug Placeholder Resolution</h2>";

// Include your files
require_once 'sqlite_utils.php';

echo "<h3>1. Testing SQLite Connection</h3>";

try {
    // Test different possible paths for dashboard.db
    $possible_paths = [
        '../sqlite/dashboard.db',
        './dashboard.db',
        'dashboard.db',
        './sqlite/dashboard.db'
    ];
    
    $db_path = null;
    foreach ($possible_paths as $path) {
        echo "Checking path: $path<br>";
        if (file_exists($path)) {
            $db_path = $path;
            echo "✅ Found database at: $path<br>";
            break;
        } else {
            echo "❌ Not found at: $path<br>";
        }
    }
    
    if (!$db_path) {
        echo "<strong>❌ DATABASE NOT FOUND!</strong><br>";
        echo "Current directory: " . getcwd() . "<br>";
        echo "Directory contents:<br>";
        $files = scandir('.');
        foreach ($files as $file) {
            if ($file !== '.' && $file !== '..') {
                echo "- $file<br>";
            }
        }
        
        echo "<h3>Creating Test Database</h3>";
        // Create a test database
        $db_path = './dashboard.db';
        $db = new PDO('sqlite:' . $db_path);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        
        // Create tables
        $db->exec("
            CREATE TABLE IF NOT EXISTS lu_cerner_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                parameter TEXT NOT NULL,
                codes TEXT NOT NULL
            )
        ");
        
        $db->exec("
            CREATE TABLE IF NOT EXISTS lu_ward_codes (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                ward TEXT NOT NULL,
                code TEXT NOT NULL
            )
        ");
        
        // Insert sample data
        $db->exec("
            INSERT OR REPLACE INTO lu_cerner_codes (parameter, codes) VALUES
            ('sodium', '123456,789012'),
            ('potassium', '345678,901234'),
            ('creatinine', '567890,123456'),
            ('glucose', '789012,345678'),
            ('albumin', '901234,567890')
        ");
        
        $db->exec("
            INSERT OR REPLACE INTO lu_ward_codes (ward, code) VALUES
            ('BA-Beech', '20417393'),
            ('BA-Cedar', '20417637'),
            ('BA-Damson Ward', '20418325'),
            ('BA-Larch', '20419145'),
            ('BA-ED', '20421737'),
            ('BA-Rainbow Ward', '121625495'),
            ('ICU', '20421000'),
            ('beech', '20417393'),
            ('damson', '20418325')
        ");
        
        echo "✅ Created test database with sample data<br>";
    }
    
    $db = new PDO('sqlite:' . $db_path);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    
    echo "✅ Successfully connected to SQLite database<br>";
    
} catch (PDOException $e) {
    echo "❌ SQLite connection error: " . $e->getMessage() . "<br>";
    die();
}

echo "<h3>2. Testing Table Structure</h3>";

try {
    // Check if tables exist
    $tables = ['lu_cerner_codes', 'lu_ward_codes'];
    
    foreach ($tables as $table) {
        $stmt = $db->prepare("SELECT name FROM sqlite_master WHERE type='table' AND name=?");
        $stmt->execute([$table]);
        $exists = $stmt->fetch();
        
        if ($exists) {
            echo "✅ Table '$table' exists<br>";
            
            // Show table structure
            $stmt = $db->prepare("PRAGMA table_info($table)");
            $stmt->execute();
            $columns = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "&nbsp;&nbsp;Columns: ";
            foreach ($columns as $col) {
                echo $col['name'] . " (" . $col['type'] . "), ";
            }
            echo "<br>";
            
            // Show sample data
            $stmt = $db->prepare("SELECT * FROM $table LIMIT 5");
            $stmt->execute();
            $data = $stmt->fetchAll(PDO::FETCH_ASSOC);
            
            echo "&nbsp;&nbsp;Sample data:<br>";
            foreach ($data as $row) {
                echo "&nbsp;&nbsp;&nbsp;&nbsp;" . json_encode($row) . "<br>";
            }
            
        } else {
            echo "❌ Table '$table' does not exist<br>";
        }
    }
    
} catch (PDOException $e) {
    echo "❌ Error checking tables: " . $e->getMessage() . "<br>";
}

echo "<h3>3. Testing Lab Code Lookup</h3>";

try {
    $test_parameters = ['sodium', 'SODIUM', 'Sodium', 'potassium', 'nonexistent'];
    
    foreach ($test_parameters as $param) {
        echo "Testing parameter: '$param'<br>";
        
        // Exact match
        $stmt = $db->prepare("SELECT codes FROM lu_cerner_codes WHERE LOWER(parameter) = LOWER(?)");
        $stmt->execute([$param]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($result) {
            echo "&nbsp;&nbsp;✅ Found codes: " . $result['codes'] . "<br>";
        } else {
            echo "&nbsp;&nbsp;❌ No codes found<br>";
        }
    }
    
} catch (PDOException $e) {
    echo "❌ Error testing lab codes: " . $e->getMessage() . "<br>";
}

echo "<h3>4. Testing Ward Code Lookup</h3>";

try {
    $test_wards = ['beech', 'BEECH', 'Beech', 'BA-Beech', 'damson', 'nonexistent'];
    
    foreach ($test_wards as $ward) {
        echo "Testing ward: '$ward'<br>";
        
        // Fuzzy match
        $search_pattern = '%' . $ward . '%';
        $stmt = $db->prepare("SELECT code FROM lu_ward_codes WHERE LOWER(ward) LIKE LOWER(?)");
        $stmt->execute([$search_pattern]);
        $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (!empty($results)) {
            $codes = array_column($results, 'code');
            echo "&nbsp;&nbsp;✅ Found codes: " . implode(',', $codes) . "<br>";
        } else {
            echo "&nbsp;&nbsp;❌ No codes found<br>";
        }
    }
    
} catch (PDOException $e) {
    echo "❌ Error testing ward codes: " . $e->getMessage() . "<br>";
}

echo "<h3>5. Testing Full Placeholder Resolution</h3>";

function testResolveCodePlaceholders($sql) {
    global $db;
    
    echo "Testing SQL: " . htmlspecialchars(substr($sql, 0, 200)) . "...<br>";
    
    // Find all [WORD_CODES] placeholders
    $codes_pattern = '/\[([A-Z_]+)_CODES\]/';
    if (preg_match_all($codes_pattern, $sql, $matches)) {
        echo "Found placeholders: " . implode(', ', $matches[0]) . "<br>";
        
        for ($i = 0; $i < count($matches[0]); $i++) {
            $full_match = $matches[0][$i];
            $parameter_part = $matches[1][$i];
            
            echo "&nbsp;&nbsp;Processing: $full_match (parameter: $parameter_part)<br>";
            
            // Try lab codes first
            $stmt = $db->prepare("SELECT codes FROM lu_cerner_codes WHERE LOWER(parameter) = LOWER(?)");
            $stmt->execute([$parameter_part]);
            $lab_result = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if ($lab_result) {
                echo "&nbsp;&nbsp;&nbsp;&nbsp;✅ Found lab codes: " . $lab_result['codes'] . "<br>";
                $sql = str_replace($full_match, $lab_result['codes'], $sql);
            } else {
                // Try ward codes
                $search_pattern = '%' . $parameter_part . '%';
                $stmt = $db->prepare("SELECT code FROM lu_ward_codes WHERE LOWER(ward) LIKE LOWER(?)");
                $stmt->execute([$search_pattern]);
                $ward_results = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                if (!empty($ward_results)) {
                    $codes = array_column($ward_results, 'code');
                    $codes_string = implode(',', $codes);
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;✅ Found ward codes: " . $codes_string . "<br>";
                    $sql = str_replace($full_match, $codes_string, $sql);
                } else {
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;❌ No codes found for $parameter_part<br>";
                    $sql = str_replace($full_match, "/* NO CODES FOR $parameter_part */", $sql);
                }
            }
        }
    } else {
        echo "No placeholders found<br>";
    }
    
    echo "<strong>Final SQL:</strong><br>";
    echo "<pre>" . htmlspecialchars($sql) . "</pre>";
    
    return $sql;
}

// Test with sample SQL
$test_sql = "SELECT * FROM clinical_event WHERE event_cd IN ([SODIUM_CODES]) AND loc_nurse_unit_cd IN ([BEECH_CODES])";
testResolveCodePlaceholders($test_sql);

echo "<h3>6. Recommendations</h3>";
echo "<ul>";
echo "<li>If tables don't exist, run the SQLite initialization code above</li>";
echo "<li>If sodium codes aren't found, add them to lu_cerner_codes table</li>";
echo "<li>Check that your actual database path matches what the code expects</li>";
echo "<li>Verify the table column names match: 'parameter' and 'codes' for lu_cerner_codes</li>";
echo "<li>Verify the table column names match: 'ward' and 'code' for lu_ward_codes</li>";
echo "</ul>";

?>
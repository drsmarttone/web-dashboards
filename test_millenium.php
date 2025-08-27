<?php
/**
 * Simple test to verify millenium_search.php works
 * Visit this in your browser to test the backend
 */

// Include your Oracle utilities to test connection
require_once 'oracle_utils.php';

echo "<h2>Millenium Explorer Backend Test</h2>";

// Test 1: Check if Oracle connection works
echo "<h3>1. Testing Oracle Connection</h3>";
try {
    $conn = connectToOracle('dashboard');
    if ($conn) {
        echo "✅ Oracle connection successful<br>";
        oci_close($conn);
    } else {
        echo "❌ Oracle connection failed<br>";
    }
} catch (Exception $e) {
    echo "❌ Oracle connection error: " . $e->getMessage() . "<br>";
}

// Test 2: Test a simple query
echo "<h3>2. Testing Simple Query</h3>";
try {
    $testSql = "SELECT COUNT(*) as total FROM code_value WHERE ROWNUM <= 10";
    $result = getMultipleRows($testSql);
    
    if (!empty($result)) {
        echo "✅ Query executed successfully<br>";
        echo "Sample count: " . $result[0]['TOTAL'] . "<br>";
    } else {
        echo "❌ Query returned no results<br>";
    }
} catch (Exception $e) {
    echo "❌ Query error: " . $e->getMessage() . "<br>";
}

// Test 3: Test search functionality with debugging
echo "<h3>3. Testing Search Function</h3>";
try {
    // First, let's see if there are any active code_value records at all
    $testSql1 = "SELECT COUNT(*) as total FROM code_value WHERE active_ind = 1 AND ROWNUM <= 100";
    $result1 = getMultipleRows($testSql1);
    
    if (!empty($result1)) {
        echo "✅ Found " . $result1[0]['TOTAL'] . " active code_value records<br>";
    } else {
        echo "❌ No active code_value records found<br>";
    }
    
    // Let's look at a few sample records
    $sampleSql = "SELECT code_value, display FROM code_value WHERE active_ind = 1 AND ROWNUM <= 5 ORDER BY display";
    $sampleResult = getMultipleRows($sampleSql);
    
    echo "<strong>Sample records:</strong><br>";
    foreach ($sampleResult as $row) {
        echo "Code: " . $row['CODE_VALUE'] . " - Display: '" . $row['DISPLAY'] . "'<br>";
    }
    
    // Test search with different patterns
    $searchTerms = ['Pain', 'Blood', 'Sodium', 'Temperature'];
    
    foreach ($searchTerms as $searchTerm) {
        $likePattern = '%' . $searchTerm . '%';
        
        $searchSql = "
            SELECT COUNT(*) as total 
            FROM code_value 
            WHERE UPPER(display) LIKE UPPER(:search_term)
            AND active_ind = 1
        ";
        
        $searchResult = getMultipleRows($searchSql, [':search_term' => $likePattern]);
        
        if (!empty($searchResult)) {
            $count = $searchResult[0]['TOTAL'];
            echo "✅ Search for '$searchTerm': Found $count records<br>";
            
            // Show a few examples
            if ($count > 0) {
                $exampleSql = "
                    SELECT display 
                    FROM code_value 
                    WHERE UPPER(display) LIKE UPPER(:search_term)
                    AND active_ind = 1 
                    AND ROWNUM <= 3
                    ORDER BY display
                ";
                
                $examples = getMultipleRows($exampleSql, [':search_term' => $likePattern]);
                foreach ($examples as $example) {
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;Example: '" . $example['DISPLAY'] . "'<br>";
                }
            }
        } else {
            echo "❌ Search for '$searchTerm' failed<br>";
        }
    }
    
} catch (Exception $e) {
    echo "❌ Search error: " . $e->getMessage() . "<br>";
}

// Test 4: Test the actual API endpoint
echo "<h3>4. Testing API Endpoint</h3>";
if (file_exists('millenium_search.php')) {
    echo "✅ millenium_search.php file exists<br>";
    
    // Test the API by simulating a POST request
    $testInput = json_encode([
        'search_term' => 'Pain',
        'page' => 1,
        'page_size' => 5
    ]);
    
    echo "<strong>Testing API with 'Pain' search:</strong><br>";
    
    // Save current request method
    $originalMethod = $_SERVER['REQUEST_METHOD'] ?? '';
    
    // Simulate POST request
    $_SERVER['REQUEST_METHOD'] = 'POST';
    
    // Capture the API output
    ob_start();
    
    // Create a temporary file to simulate php://input
    $tempFile = tempnam(sys_get_temp_dir(), 'api_test');
    file_put_contents($tempFile, $testInput);
    
    // Override php://input for testing
    $originalInput = file_get_contents('php://input');
    
    try {
        // Temporarily override the input stream
        if (function_exists('stream_wrapper_unregister')) {
            stream_wrapper_unregister('php');
            stream_wrapper_register('php', 'TestPhpInputStream');
            TestPhpInputStream::$data = $testInput;
        }
        
        // Include and run the API
        include 'millenium_search.php';
        
        $apiOutput = ob_get_contents();
        
        // Try to decode the JSON response
        $jsonResponse = json_decode($apiOutput, true);
        
        if ($jsonResponse && isset($jsonResponse['data'])) {
            echo "✅ API returned valid JSON<br>";
            echo "Total records found: " . ($jsonResponse['total'] ?? 'unknown') . "<br>";
            echo "Records returned: " . count($jsonResponse['data']) . "<br>";
            
            if (!empty($jsonResponse['data'])) {
                echo "<strong>Sample API results:</strong><br>";
                foreach (array_slice($jsonResponse['data'], 0, 3) as $record) {
                    echo "&nbsp;&nbsp;&nbsp;&nbsp;Code: " . $record['code_value'] . " - Display: '" . $record['display'] . "'<br>";
                }
            }
        } else {
            echo "❌ API returned invalid JSON or error<br>";
            echo "Raw output: " . htmlspecialchars(substr($apiOutput, 0, 500)) . "<br>";
        }
        
    } catch (Exception $e) {
        echo "❌ API test error: " . $e->getMessage() . "<br>";
    } finally {
        ob_end_clean();
        
        // Restore original values
        $_SERVER['REQUEST_METHOD'] = $originalMethod;
        
        // Restore php wrapper
        if (function_exists('stream_wrapper_restore')) {
            stream_wrapper_restore('php');
        }
        
        // Clean up
        if (file_exists($tempFile)) {
            unlink($tempFile);
        }
    }
    
} else {
    echo "❌ millenium_search.php file not found<br>";
    echo "Current directory: " . getcwd() . "<br>";
    echo "Files in directory: " . implode(', ', scandir('.')) . "<br>";
}

// Helper class for testing the API
class TestPhpInputStream {
    public static $data = '';
    private $position = 0;
    
    public function stream_open($path, $mode, $options, &$opened_path) {
        $this->position = 0;
        return true;
    }
    
    public function stream_read($count) {
        $ret = substr(self::$data, $this->position, $count);
        $this->position += strlen($ret);
        return $ret;
    }
    
    public function stream_eof() {
        return $this->position >= strlen(self::$data);
    }
    
    public function stream_stat() {
        return array();
    }
    
    public function url_stat($path, $flags) {
        return array();
    }
}

echo "<hr>";
echo "<p><strong>If all tests pass, your backend should work with the Millenium Explorer!</strong></p>";
?>
<?php
/**
 * log_handler.php - Receives JavaScript logs and writes to SQLite database
 * Place this file in your web directory where JavaScript can access it
 */

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: POST');
header('Access-Control-Allow-Headers: Content-Type');

// Handle preflight requests
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit;
}

// Only accept POST requests
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['error' => 'Method not allowed']);
    exit;
}

class JavaScriptLogHandler
{
    private $dbPath;
    private $pdo = null;

    public function __construct()
    {
        // Same database path as the PHP logger
        $this->dbPath = __DIR__ . '/../sqlite/logging.db';
        $this->initializeDatabase();
    }

    private function initializeDatabase()
    {
        try {
            // Create directory if it doesn't exist
            $dir = dirname($this->dbPath);
            if (!is_dir($dir)) {
                mkdir($dir, 0755, true);
            }

            // Create SQLite connection
            $this->pdo = new PDO('sqlite:' . $this->dbPath);
            $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

            // Create table if it doesn't exist (same as PHP version)
            $this->createTableIfNotExists();

        } catch (Exception $e) {
            error_log("JS Log Handler DB Error: " . $e->getMessage());
            $this->pdo = null;
        }
    }

    private function createTableIfNotExists()
    {
        $sql = "CREATE TABLE IF NOT EXISTS debug_log (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            message TEXT NOT NULL,
            file TEXT,
            line INTEGER,
            function TEXT,
            class TEXT,
            full_path TEXT,
            stack_trace TEXT,
            timestamp REAL,
            created_at TEXT DEFAULT CURRENT_TIMESTAMP
        )";

        $this->pdo->exec($sql);
    }

    public function handleLogs($logs)
    {
        if (!$this->pdo) {
            throw new Exception('Database not available');
        }

        if (!is_array($logs)) {
            throw new Exception('Invalid logs format');
        }

        $successCount = 0;
        $errors = [];

        foreach ($logs as $logEntry) {
            try {
                $this->writeLogEntry($logEntry);
                $successCount++;
            } catch (Exception $e) {
                $errors[] = $e->getMessage();
            }
        }

        return [
            'success' => true,
            'processed' => $successCount,
            'total' => count($logs),
            'errors' => $errors
        ];
    }

    private function writeLogEntry($logEntry)
    {
        // Validate required fields
        if (!isset($logEntry['message'])) {
            throw new Exception('Message is required');
        }

        // Prepare data for database
        $data = [
            'message' => $logEntry['message'],
            'file' => $logEntry['file'] ?? null,
            'line' => isset($logEntry['line']) ? (int) $logEntry['line'] : null,
            'function' => $logEntry['function'] ?? null,
            'class' => $logEntry['class'] ?? null,
            'full_path' => $logEntry['full_path'] ?? null,
            'stack_trace' => $logEntry['stack_trace'] ?? null,
            'timestamp' => isset($logEntry['timestamp']) ? (float) $logEntry['timestamp'] : microtime(true)
        ];

        // Add JavaScript-specific info to the message if available
        $jsInfo = [];
        if (isset($logEntry['user_agent'])) {
            $jsInfo[] = "UA: " . substr($logEntry['user_agent'], 0, 100);
        }
        if (isset($logEntry['url'])) {
            $jsInfo[] = "URL: " . $logEntry['url'];
        }

        if (!empty($jsInfo)) {
            $data['message'] .= " | " . implode(" | ", $jsInfo);
        }

        // Insert into database
        $sql = "INSERT INTO debug_log 
                (message, file, line, function, class, full_path, stack_trace, timestamp) 
                VALUES (:message, :file, :line, :function, :class, :full_path, :stack_trace, :timestamp)";

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($data);
    }
}

// Main handling logic
try {
    // Get JSON input
    $input = file_get_contents('php://input');
    $data = json_decode($input, true);

    if (json_last_error() !== JSON_ERROR_NONE) {
        throw new Exception('Invalid JSON: ' . json_last_error_msg());
    }

    if (!isset($data['logs'])) {
        throw new Exception('Logs array is required');
    }

    // Process logs
    $handler = new JavaScriptLogHandler();
    $result = $handler->handleLogs($data['logs']);

    http_response_code(200);
    echo json_encode($result);

} catch (Exception $e) {
    error_log("JS Log Handler Error: " . $e->getMessage());

    http_response_code(400);
    echo json_encode([
        'success' => false,
        'error' => $e->getMessage()
    ]);
}
?>
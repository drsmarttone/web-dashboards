<?php

// File: export_sqlite.php

require_once 'sqlite_utils.php';

function exportSQLiteDatabase(): array {
    $pdo = connectToSQLite();
    $output = ['tables' => []];

    // Get all user-defined tables
    $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'")
                ->fetchAll(PDO::FETCH_COLUMN);

    foreach ($tables as $table) {
        // Get table schema
        $schema = $pdo->query("PRAGMA table_info(\"$table\")")->fetchAll();

        // Get all rows
        $data = $pdo->query("SELECT * FROM \"$table\"")->fetchAll();

        $output['tables'][$table] = [
            'schema' => $schema,
            'rows' => $data
        ];
    }

    return $output;
}

// Serve as JSON
header('Content-Type: application/json; charset=utf-8');
echo json_encode(exportSQLiteDatabase(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
<?php

// setup_pc_function.php

require_once 'sqlite_utils.php';

function createPcFunctionTableIfNotExists(): void {
    $sql = <<<SQL
    CREATE TABLE IF NOT EXISTS pc_function (
        pc_name TEXT PRIMARY KEY,
        dashboard_id INTEGER NOT NULL,
        location_cd INTEGER,
        when_added DATETIME DEFAULT (CURRENT_TIMESTAMP),
        FOREIGN KEY (dashboard_id) REFERENCES dashboards(id),
        FOREIGN KEY (location_cd) REFERENCES locations(location_cd)
    )
    SQL;

    try {
        $pdo = connectToSQLite();
        $pdo->exec($sql);
        echo "<p>✅ Table <strong>pc_function</strong> create attempted.</p>";
    } catch (PDOException $e) {
        echo "<p>❌ Failed to create table: " . htmlspecialchars($e->getMessage()) . "</p>";
        error_log("SQLite table creation failed: " . $e->getMessage());
        return;
    }

    // Check if the table is readable
    try {
        $stmt = $pdo->query("SELECT * FROM pc_function LIMIT 1");
        $stmt->fetch(PDO::FETCH_ASSOC); // intentionally discard result
        echo "<p>✅ Table <strong>pc_function</strong> exists and is readable.</p>";
    } catch (PDOException $e) {
        echo "<p>❌ Table <strong>pc_function</strong> could not be read: " . htmlspecialchars($e->getMessage()) . "</p>";
        error_log("SQLite table read failed: " . $e->getMessage());
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>Setup pc_function Table</title>
</head>
<body>
    <h2>Running pc_function Table Setup</h2>
    <?php createPcFunctionTableIfNotExists(); ?>
</body>
</html>
<?php

function getDashboardSegments(int $dashboardId): array {
    $pdo = connectToSQLite();

    $sql = "
        SELECT dc.column_title AS label,
            ss.sql_segment AS sql,
            dc.refresh_rate,
            dc.cutoff
        FROM dashboard_columns dc
        JOIN sql_segments ss ON dc.parameter_id = ss.id
        WHERE dc.dashboard_id = ?
        AND dc.include = 1
        ORDER BY dc.column_position
    ";

    $rows = getMultipleRowsSQLite($sql, [$dashboardId]);

    $segments = [];
    foreach ($rows as $row) {
        $label = $row['label'];
        unset($row['label']);

        foreach ($row as $k => $v) {
            if (is_numeric($v)) $row[$k] = (int)$v;
        }

        $segments[normalize($label)] = $row;
    }

    return $segments;
}



function normalize($value) {
    return is_string($value)
        ? strtolower(trim(preg_replace('/\s+/', ' ', $value)))
        : $value;
}
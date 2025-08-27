<?php

/**
 * Generates a unified formatter SQL query for a dashboard segment,
 * based on simplified *_expr layout keys.
 *
 * Assumes the input CTE `raw_data` contains:
 * - encntr_id
 * - segment_value
 * - segment_dt_tm
 */

function generateFormatterSQL(string $label, array $def): string {
    $exprs = [
        'segment_text_expr'   => 'segment_text',
        'segment_style_expr'  => 'segment_style',
        'segment_suffix_expr' => 'segment_suffix',
    ];

    $computed_columns = [];

    foreach ($exprs as $key => $alias) {
        if (!isset($def[$key])) continue;

        $expr = trim($def[$key]);

        if ($expr === '') {
            throw new RuntimeException("Empty expression in $key for segment '$label'");
        }

        $computed_columns[] = "$expr AS $alias";
    }

    if (empty($computed_columns)) {
        throw new RuntimeException("No formatting expressions found for segment '$label'");
    }

    $select_body = "encntr_id,\n       " . implode(",\n       ", $computed_columns);

    $final_sql = <<<SQL
SELECT $select_body
FROM raw_data
SQL;

    return $final_sql;
}

// ==========================================
// ✅ Layout block: Fall Assess_new (rewritten)
// ==========================================

$fallAssessNew = [
    'segment_value' => 'recent_fall_ass',
    'segment_dt'    => 'recent_fall_ass_dt',
    'refresh_rate'  => 900,
    'cutoff'        => null,

    'segment_text_expr' => <<<SQL
        CASE
            WHEN UPPER(segment_value) = 'NO' THEN 'Low Risk'
            WHEN UPPER(segment_value) = 'PATIENT AT RISK OF FALLS' THEN 'Med Risk'
            WHEN UPPER(segment_value) = 'PATIENT AT HIGH RISK OF FALLS' THEN 'High Risk'
            ELSE NULL
        END
    SQL,

    'segment_suffix_expr' => <<<SQL
        CASE
            WHEN segment_value IS NOT NULL
                AND (UPPER(segment_value) IN ('NO', 'PATIENT AT RISK OF FALLS', 'PATIENT AT HIGH RISK OF FALLS'))
                AND segment_dt_tm < SYSDATE - 7 THEN
                '(' || TRUNC(SYSDATE - segment_dt_tm) || 'd ago)'
            ELSE ''
        END
    SQL,

    'segment_style_expr' => <<<SQL
        CASE
            WHEN segment_value IS NULL THEN NULL
            WHEN UPPER(segment_value) IN ('NO', 'PATIENT AT RISK OF FALLS', 'PATIENT AT HIGH RISK OF FALLS') THEN
                TRIM(BOTH ' ' FROM
                    CASE
                        WHEN UPPER(segment_value) = 'NO' THEN 'risk_low'
                        WHEN UPPER(segment_value) = 'PATIENT AT RISK OF FALLS' THEN 'risk_moderate'
                        WHEN UPPER(segment_value) = 'PATIENT AT HIGH RISK OF FALLS' THEN 'risk_high'
                    END
                    || ' ' ||
                    CASE
                        WHEN segment_dt_tm < SYSDATE - 7 THEN 'time_stale'
                        ELSE 'time_fresh'
                    END
                )
            ELSE NULL
        END
    SQL,
];

// ==========================================
// 🧪 Run generator
// ==========================================

try {
    $sql = generateFormatterSQL('Fall Assess_new', $fallAssessNew);
    echo "=== Generated Formatter SQL ===\n\n$sql\n";
} catch (Exception $e) {
    echo "ERROR: " . $e->getMessage() . "\n";
}
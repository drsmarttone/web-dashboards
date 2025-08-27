<?php
/**
 * Monolithic SQL Query Builder - Fixed Version
 * 
 * Builds a single comprehensive SQL query that includes the cohort and all column queries
 * as subqueries, eliminating the need for multiple database round-trips.
 */

class MonolithicSQLBuilder {
    
    private $structure;
    private $ward_cd;
    private $dashboard_id;
    
    public function __construct(array $structure, int $ward_cd, int $dashboard_id = null) {
        $this->structure = $structure;
        $this->ward_cd = $ward_cd;
        $this->dashboard_id = $dashboard_id;
    }
    
    /**
     * Build the complete monolithic SQL query
     */
    public function buildMonolithicSQL(): string {
        $cohort_sql = $this->getCohortSQL();
        $column_subqueries = $this->buildColumnSubqueries();
        
        if (empty($column_subqueries)) {
            // No columns defined, just return cohort
            return $cohort_sql;
        }
        
        // Build the main SELECT with all column subqueries as CTEs
        $cte_parts = ["base_cohort AS (\n    {$cohort_sql}\n)"];
        $select_parts = ['base_cohort.encntr_id'];
        $join_parts = [];
        
        $segment_counter = 0;
        foreach ($column_subqueries as $label => $subquery_info) {
            $segment_counter++;
            $alias = $this->sanitizeAlias($label);
            $cte_name = "seg_{$segment_counter}";
            
            if ($subquery_info['type'] === 'segment_id') {
                // Create a CTE for each segment
                $cte_parts[] = "{$cte_name} AS (\n    SELECT base_cohort.encntr_id, {$subquery_info['sql']}\n    FROM base_cohort\n)";
                
                $select_parts[] = "{$cte_name}.segment_value AS {$alias}_value";
                $select_parts[] = "{$cte_name}.segment_dt_tm AS {$alias}_dt";
                
                $join_parts[] = "LEFT JOIN {$cte_name} ON base_cohort.encntr_id = {$cte_name}.encntr_id";
                
            } else {
                // For simpler expressions, use direct subqueries in SELECT
                $select_parts[] = "({$subquery_info['sql']}) AS {$alias}_value";
                $select_parts[] = "NULL AS {$alias}_dt";
            }
        }
        
        // Construct the final query
        $with_clause = "WITH " . implode(",\n", $cte_parts);
        $main_select = "SELECT " . implode(",\n       ", $select_parts);
        $from_clause = "FROM base_cohort";
        
        if (!empty($join_parts)) {
            $from_clause .= "\n" . implode("\n", $join_parts);
        }
        
        return "{$with_clause}\n{$main_select}\n{$from_clause}";
    }
    
    /**
     * Get the cohort SQL with ward substitution
     */
    private function getCohortSQL(): string {
        $cohort_sql = $this->structure['_cohort'] ?? '';
        if (empty($cohort_sql)) {
            throw new RuntimeException("No cohort SQL found in dashboard structure");
        }
        
        // Replace ward placeholders
        $cohort_sql = str_replace('[ward_cd]', (string)$this->ward_cd, $cohort_sql);
        $cohort_sql = str_replace('{{ward_cd}}', (string)$this->ward_cd, $cohort_sql);
        
        return $cohort_sql;
    }
    
    /**
     * Build subqueries for all columns
     */
    private function buildColumnSubqueries(): array {
        $subqueries = [];
        
        foreach ($this->structure as $label => $def) {
            if (str_starts_with($label, '_')) {
                continue; // Skip metadata
            }
            
            $subquery = $this->buildColumnSubquery($label, $def);
            if ($subquery) {
                $subqueries[$label] = $subquery;
            }
        }
        
        return $subqueries;
    }
    
    /**
     * Build subquery for a single column
     */
    private function buildColumnSubquery(string $label, array $def): ?array {
        // Handle segment ID based columns
        if (!empty($def['sql_segment_id'])) {
            try {
                // Use the existing function to get segment expressions
                if (!function_exists('getSegmentExpressionsById')) {
                    error_log("MONOLITHIC: getSegmentExpressionsById function not found");
                    return null;
                }
                
                $segment_info = getSegmentExpressionsById((int)$def['sql_segment_id']);
                $value_expr = $segment_info['segment_value_expr'];
                $dt_expr = $segment_info['segment_dt_expr'] ?? 'NULL';
                
                if (!$value_expr) {
                    error_log("MONOLITHIC: No value expression for segment ID {$def['sql_segment_id']}");
                    return null;
                }
                
                // Process placeholders if function exists
                if (function_exists('processAllPlaceholdersWorking')) {
                    $value_expr = processAllPlaceholdersWorking($value_expr);
                    $dt_expr = processAllPlaceholdersWorking($dt_expr);
                } else {
                    error_log("MONOLITHIC: processAllPlaceholdersWorking function not found, using raw expressions");
                }
                
                // Ensure proper wrapping if function exists
                if (function_exists('ensureWrappedExpression')) {
                    $value_expr = ensureWrappedExpression($value_expr);
                    $dt_expr = (!$dt_expr || strtolower($dt_expr) === 'null') ? 'NULL' : ensureWrappedExpression($dt_expr);
                }
                
                // Oracle-specific formatting
                $subquery_sql = "{$value_expr} AS segment_value, TO_CHAR({$dt_expr}, 'YYYY-MM-DD HH24:MI:SS') AS segment_dt_tm";
                
                return [
                    'type' => 'segment_id',
                    'sql' => $subquery_sql,
                    'original_segment_id' => $def['sql_segment_id']
                ];
                
            } catch (Exception $e) {
                error_log("MONOLITHIC: Error processing segment ID {$def['sql_segment_id']}: " . $e->getMessage());
                return null;
            }
        }
        
        // Handle direct SQL columns (legacy)
        if (!empty($def['segment_value'])) {
            $sql = $this->processPlaceholders($def['segment_value']);
            return [
                'type' => 'direct_sql',
                'sql' => $sql
            ];
        }
        
        // Handle expression-based columns
        if (!empty($def['segment_value_expr'])) {
            $expr = $this->processPlaceholders($def['segment_value_expr']);
            if (function_exists('ensureWrappedExpression')) {
                $expr = ensureWrappedExpression($expr);
            }
            return [
                'type' => 'expression',
                'sql' => $expr
            ];
        }
        
        error_log("MONOLITHIC: No valid SQL found for column '{$label}'");
        return null;
    }
    
    /**
     * Process placeholders in SQL expressions
     */
    private function processPlaceholders(string $expression): string {
        if (empty($expression)) {
            return $expression;
        }
        
        // Use the existing function if available
        if (function_exists('processAllPlaceholdersWorking')) {
            return processAllPlaceholdersWorking($expression);
        }
        
        // Fallback placeholder processing
        error_log("MONOLITHIC: Using fallback placeholder processing for: $expression");
        
        // First, replace segment placeholders if functions exist
        if (function_exists('getSegmentByTitle') && function_exists('populate_placeholder')) {
            $expression = preg_replace_callback('/\[([a-zA-Z_][a-zA-Z0-9_]*)\]/', function($matches) {
                $placeholder = $matches[1];
                $full_placeholder = $matches[0];
                
                try {
                    $segment = getSegmentByTitle($placeholder);
                    if ($segment && !empty($segment['segment_value_expr'])) {
                        $replacement = $segment['segment_value_expr'];
                        
                        // Process nested Cerner code placeholders
                        $replacement = populate_placeholder(
                            $replacement,
                            'lu_cerner_codes',
                            'parameter',
                            'codes',
                            '[',
                            ']'
                        );
                        
                        // Fix common Oracle ambiguity issues
                        $replacement = $this->fixOracleAmbiguities($replacement);
                        
                        if (function_exists('ensureWrappedExpression')) {
                            return ensureWrappedExpression($replacement);
                        }
                        return $replacement;
                    }
                    
                    // Leave for Cerner processing
                    return $full_placeholder;
                    
                } catch (Exception $e) {
                    error_log("MONOLITHIC: Error with placeholder '{$placeholder}': " . $e->getMessage());
                    return $full_placeholder;
                }
            }, $expression);
            
            // Then process Cerner code placeholders
            $expression = populate_placeholder(
                $expression,
                'lu_cerner_codes',
                'parameter',
                'codes',
                '[',
                ']'
            );
        }
        
        return $expression;
    }
    
    /**
     * Fix common Oracle ambiguity issues
     */
    private function fixOracleAmbiguities(string $sql): string {
        // Fix gender segment ambiguities
        if (stripos($sql, 'from code_value join person') !== false) {
            $sql = preg_replace(
                '/join\s+person\s+on\s+sex_cd\s*=\s*code_value/i',
                'join person on person.sex_cd = code_value.code_value',
                $sql
            );
            $sql = preg_replace(
                '/where\s+person_id\s*=\s*base_cohort\.person_id/i',
                'where person.person_id = base_cohort.person_id',
                $sql
            );
        }
        
        // Fix encounter table ambiguities
        $sql = preg_replace('/\bencntr_id\b(?!\.)/', 'base_cohort.encntr_id', $sql);
        $sql = preg_replace('/\bperson_id\b(?!\.)/', 'base_cohort.person_id', $sql);
        
        return $sql;
    }
    
    /**
     * Sanitize column label to create valid SQL alias
     */
    public function sanitizeAlias(string $label): string {
        // Remove special characters and replace with underscores
        $alias = preg_replace('/[^a-zA-Z0-9_]/', '_', $label);
        
        // Ensure it starts with a letter or underscore
        if (preg_match('/^[0-9]/', $alias)) {
            $alias = 'col_' . $alias;
        }
        
        // Limit length to 30 characters (Oracle limit)
        if (strlen($alias) > 30) {
            $alias = substr($alias, 0, 27) . '_' . substr(md5($label), 0, 2);
        }
        
        return strtolower($alias);
    }
    
    /**
     * Apply formatters to the results after execution
     */
    public function applyFormatterToResults(array $raw_results, string $label, array $def): array {
        if (empty($def['formatter'])) {
            // No formatter, return as-is
            $formatted_results = [];
            foreach ($raw_results as $row) {
                $alias = $this->sanitizeAlias($label);
                $formatted_results[$row['ENCNTR_ID']] = [
                    'value' => $row[strtoupper($alias . '_value')] ?? '',
                    'dt' => $row[strtoupper($alias . '_dt')] ?? null,
                    'suffix' => '',
                    'style' => ''
                ];
            }
            return $formatted_results;
        }
        
        // Convert raw results to segment data format for formatter
        $segment_data = [];
        $alias = $this->sanitizeAlias($label);
        
        foreach ($raw_results as $row) {
            $segment_data[$row['ENCNTR_ID']] = [
                'segment_value' => $row[strtoupper($alias . '_value')] ?? '',
                'segment_dt_tm' => $row[strtoupper($alias . '_dt')] ?? null
            ];
        }
        
        // Apply the existing formatter logic if function exists
        if (function_exists('applyFormatterEnhanced')) {
            $dashboard_id = $def['dashboard_id'] ?? $this->dashboard_id;
            $formatted_result = applyFormatterEnhanced($segment_data, $def['formatter'], $label, $dashboard_id);
            return $formatted_result['data'] ?? [];
        } else {
            error_log("MONOLITHIC: applyFormatterEnhanced function not found, returning raw data");
            return $formatted_results ?? [];
        }
    }
}

/**
 * Enhanced resolve_all_segments function using monolithic SQL
 */
function resolve_all_segments_monolithic(array $structure, string $cohort_query, int $ward_cd, int $dashboard_id = null): array {
    $debug_errors = [];
    $segment_results = [];
    $segment_timings = [];
    
    try {
        // Build the monolithic SQL
        $builder = new MonolithicSQLBuilder($structure, $ward_cd, $dashboard_id);
        $monolithic_sql = $builder->buildMonolithicSQL();
        
        error_log("MONOLITHIC SQL BUILDER: Generated query:");
        error_log($monolithic_sql);
        
        // Execute the monolithic query
        $start_time = microtime(true);
        
        if (!function_exists('connectToOracle')) {
            throw new RuntimeException("connectToOracle function not available");
        }
        
        $conn = connectToOracle('dashboard');
        
        if (!function_exists('getOracleRowsWithErrors')) {
            throw new RuntimeException("getOracleRowsWithErrors function not available");
        }
        
        $result = getOracleRowsWithErrors(
            sql: $monolithic_sql,
            conn: $conn,
            timeout_ms: 30000 // Increased timeout for large query
        );
        
        $total_duration = (microtime(true) - $start_time) * 1000;
        $segment_timings['_monolithic_query'] = $total_duration;
        
        if ($result['error']) {
            $debug_errors[] = ['segment_label' => '_monolithic_query', 'error' => $result['error']];
            return [[], $debug_errors, $segment_timings];
        }
        
        $raw_results = $result['rows'];
        error_log("MONOLITHIC SQL: Retrieved " . count($raw_results) . " rows in {$total_duration}ms");
        
        // Process each column's results and apply formatters
        foreach ($structure as $label => $def) {
            if (str_starts_with($label, '_')) continue;
            
            $formatter_start = microtime(true);
            
            try {
                $column_results = $builder->applyFormatterToResults($raw_results, $label, $def);
                $segment_results[$label] = $column_results;
                
            } catch (Exception $e) {
                error_log("MONOLITHIC: Error applying formatter for '{$label}': " . $e->getMessage());
                $debug_errors[] = [
                    'segment_label' => $label,
                    'error' => "Formatter error: " . $e->getMessage()
                ];
                
                // Fallback: create basic results
                $alias = $builder->sanitizeAlias($label);
                $segment_results[$label] = [];
                foreach ($raw_results as $row) {
                    $segment_results[$label][$row['ENCNTR_ID']] = [
                        'value' => $row[strtoupper($alias . '_value')] ?? '',
                        'dt' => $row[strtoupper($alias . '_dt')] ?? null,
                        'suffix' => '',
                        'style' => 'error'
                    ];
                }
            }
            
            $segment_timings[$label] = (microtime(true) - $formatter_start) * 1000;
        }
        
        if (function_exists('disconnect')) {
            disconnect(null, $conn);
        }
        
        error_log("MONOLITHIC SQL: Total processing time: " . round($total_duration, 1) . "ms");
        
        return [$segment_results, $debug_errors, $segment_timings];
        
    } catch (Exception $e) {
        error_log("MONOLITHIC SQL: Fatal error: " . $e->getMessage());
        $debug_errors[] = [
            'segment_label' => '_monolithic_builder',
            'error' => "Monolithic SQL builder error: " . $e->getMessage()
        ];
        
        // Fallback to original method
        error_log("MONOLITHIC SQL: Falling back to original resolve_all_segments method");
        if (function_exists('resolve_all_segments')) {
            return resolve_all_segments($structure, $cohort_query, $ward_cd);
        } else {
            return [[], $debug_errors, $segment_timings];
        }
    }
}

// Note: isCohortQuery() and buildCohortCTEFromRows() functions are 
// already defined in cohort_cache_system.php to avoid redeclaration errors

?>
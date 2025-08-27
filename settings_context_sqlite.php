<?php
require_once __DIR__ . '/sqlite_utils.php';

const INPUT_TOKEN_RX = '/\{\{(?:input:)?([a-z0-9_]+)\}\}/i';

/** Extract token names from SQL ({{input:name}} or {{name}}) */
function extractRequiredInputsFromSQL(string $sql): array {
    preg_match_all(INPUT_TOKEN_RX, $sql, $m);
    if (empty($m[1])) return [];
    return array_values(array_unique(array_map('strtolower', $m[1])));
}

/** Get all context definitions (indexed by name) */
function getContextDefinitionsSQLite(): array {
    $res = getLocalRowsWithErrors("SELECT * FROM context_definitions ORDER BY name", [], 'context_definitions');
    // if ($res['error']) {
    //     throw new RuntimeException($res['error']);
    // }
    $rows = $res['rows'];
    $defs = [];
    foreach ($rows as $r) $defs[strtolower($r['name'])] = $r;
    return $defs;
}

/** Get one context definition by name (or null) */
function getContextDefinitionSQLite(string $name): ?array {
    $res = getLocalRowsWithErrors("SELECT * FROM context_definitions WHERE LOWER(name)=LOWER(?) LIMIT 1", [$name], 'context_definition');
    if ($res['error']) {
        throw new RuntimeException($res['error']);
    }
    $rows = $res['rows'];
    return $rows[0] ?? null;
}

/** Get saved context values for a client; optionally only for a subset of names */
function getClientContextValuesSQLite(string $client, ?array $names = null): array {
    if ($names && count($names)) {
        $placeholders = implode(',', array_fill(0, count($names), '?'));
        $params = array_merge([$client], array_map('strtolower', $names));
        $sql = "SELECT LOWER(name) AS name, value FROM context_client_values WHERE client=? AND LOWER(name) IN ($placeholders)";
    } else {
        $params = [$client];
        $sql = "SELECT LOWER(name) AS name, value FROM context_client_values WHERE client=?";
    }
    $res = getLocalRowsWithErrors($sql, $params, 'context_client_values');
    if ($res['error']) {
        throw new RuntimeException($res['error']);
    }
    $rows = $res['rows'];
    $out = [];
    foreach ($rows as $r) $out[$r['name']] = $r['value'];
    return $out;
}

// Put near the other helpers
function validateContextValue(string $name, $value): array {
    $def = getContextDefinitionSQLite($name);
    if (!$def) {
        return ['ok' => false, 'error' => "Unknown context '$name'"];
    }
    // Coerce empties to null
    if ($value === '' || $value === null) {
        // Treat empty as unset; caller can decide to save null or skip
        return ['ok' => true, 'value' => null];
    }

    $type = $def['type'];
    if ($type === 'number') {
        if (!is_numeric($value)) return ['ok' => false, 'error' => "Invalid number for $name"];
        return ['ok' => true, 'value' => (string)intval($value)];
    }

    // For select sources, enforce membership
    if ($type === 'select') {
        try {
            $opts = getContextOptionsSQLite($name, null, 1000);
        } catch (Throwable $e) {
            return ['ok' => false, 'error' => "Options unavailable for $name: ".$e->getMessage()];
        }
        $allowed = array_column($opts, 'value');
        if (!in_array((string)$value, array_map('strval', $allowed), true)) {
            return ['ok' => false, 'error' => "Value not permitted for $name"];
        }
        return ['ok' => true, 'value' => (string)$value];
    }

    // string or anything else
    return ['ok' => true, 'value' => (string)$value];
}

/** Save/update a single client context value */
function saveClientContextValueSQLite(string $client, string $name, ?string $value): void {
    executeSQLite(
        "INSERT INTO context_client_values (client, name, value) VALUES (?, LOWER(?), ?)
            ON CONFLICT(client,name) DO UPDATE SET value=excluded.value",
        [$client, $name, $value]
    );
}

/** Return ['values'=>[name=>value], 'missing'=>[...], 'types'=>[name=>type]] for required names */
function resolveClientContextSQLite(string $client, array $required): array {
    $required = array_values(array_unique(array_map('strtolower', $required)));
    $defsAll = getContextDefinitionsSQLite();

    // Fail fast if any required token lacks a definition
    $undef = array_values(array_diff($required, array_keys($defsAll)));
    if (!empty($undef)) {
        throw new RuntimeException("Missing context definitions for: " . implode(', ', $undef));
    }

    $saved = getClientContextValuesSQLite($client, $required);

    $values = [];
    $missing = [];
    $types = [];

    foreach ($required as $name) {
        $def = $defsAll[$name];
        $types[$name] = $def['type'];

        $val = $saved[$name] ?? null;
        if ($val === null || $val === '') {
            $missing[] = $name;
            continue;
        }

        // Basic type enforcement/coercion
        if ($def['type'] === 'number') {
            if (!is_numeric($val)) { $missing[] = $name; continue; }
            $val = (string)intval($val);
        } else {
            $val = (string)$val;
        }

        $values[$name] = $val;
    }

    return ['values' => $values, 'missing' => $missing, 'types' => $types];
}

/** Options for a context input; supports source: static|sqlite|function */
function getContextOptionsSQLite(string $name, ?string $q = null, int $limit = 25): array {
    $def = getContextDefinitionSQLite($name);
    if (!$def) return [];

    $source = $def['source'];
    $payload = $def['source_payload'] ?? '';

    if ($source === 'static') {
        $data = json_decode($payload ?: '{}', true);
        return $data['options'] ?? [];
    }

    if ($source === 'sqlite') {
        // If you want search, allow :q and :limit named params in the SQL
        $sql = $payload;
        $params = [];
        if ($q !== null && strpos($sql, ':q') !== false) {
            $params[':q'] = "%$q%";
        }
        if (strpos($sql, ':limit') !== false) {
            $params[':limit'] = $limit;
        }
        // Fallback if no named params are used
        $res = getLocalRowsWithErrors($sql, isAssocArray($params) ? $params : [], 'context_options');
        if ($res['error']) {
            throw new RuntimeException($res['error']);
        }
        $rows = $res['rows'];
        // Expect rows with columns value,label
        return array_map(function($r){ return ['value'=>$r['value'], 'label'=>$r['label']]; }, $rows);
    }

    if ($source === 'function') {
        $fn = trim((string)$payload);
        if ($fn === '' || !function_exists($fn)) return [];
        $rows = call_user_func($fn, $q, $limit);
        return is_array($rows) ? $rows : [];
    }

    return [];
}

/** Simple helper to detect associative array (for named params) */
function isAssocArray(array $arr): bool {
    foreach (array_keys($arr) as $k) if (!is_int($k)) return true;
    return false;
}

/** Substitute validated values into SQL (use only after resolve) */
function substituteContextInputs(string $sql, array $values, array $typesByName): string {
    foreach ($values as $name => $val) {
        $type = $typesByName[$name] ?? 'string';
        if ($type === 'number') {
            $safe = (string)intval($val);
        } else {
            // quote single quotes
            $safe = "'" . str_replace("'", "''", (string)$val) . "'";
        }
        $pattern = '/\{\{(?:input:)?' . preg_quote($name, '/') . '\}\}/i';
        $sql = preg_replace($pattern, $safe, $sql);
    }
    return $sql;
}

/** Utility: get required names for a dashboard id */
function getDashboardRequiredInputsSQLite(int $dashboardId): array {
    $group_sql = getScalarValueSQLite("SELECT group_sql FROM dashboards WHERE id=? LIMIT 1", [$dashboardId]) ?? '';
    return extractRequiredInputsFromSQL($group_sql);
}
<?php

function cache_get(string $type, string $ward_cd, string $label = '', int $ttl_seconds = 300): ?array {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    // FORCE RELOAD: bypass cache via URL
    if (!empty($_GET['force'])) {
        error_log("Bypassing cache for $type:$label (force=1)");
        return null;
    }

    $key = build_cache_key($type, $ward_cd, $label);
    $time_key = $key . "_time";

    $data = $_SESSION[$key] ?? null;
    $cached_at = $_SESSION[$time_key] ?? 0;

    if (!$data || (time() - $cached_at) > $ttl_seconds) {
        return null;
    }

    return $data;
}

function cache_set(string $type, string $ward_cd, array $data, string $label = ''): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }

    $key = build_cache_key($type, $ward_cd, $label);
    $time_key = $key . "_time";

    $_SESSION[$key] = $data;
    $_SESSION[$time_key] = time();
}

function build_cache_key(string $type, string $ward_cd, string $label = ''): string {
    if ($type === 'cohort') {
        return "cohort_$ward_cd";
    } elseif ($type === 'segment') {
        return "segment_{$label}_{$ward_cd}";
    } else {
        throw new InvalidArgumentException("Unknown cache type: $type");
    }
}

function fetch_cohort(string $ward_cd, int $ttl_seconds = 1): array {
    return cache_fetch(
        'cohort', null,
        $ward_cd,
        fn() => selectCohort($ward_cd),
        $ttl_seconds
    );
}

function fetch_segment(string $label, array $encntr_ids, string $ward_cd, string $sql, int $ttl_seconds = 300): array {
    return cache_fetch(
        'segment', $label,
        $ward_cd,
        fn() => getSegmentValues($encntr_ids, $sql, $label),
        $ttl_seconds
    );
}

function cache_fetch(
    string $type,
    ?string $label,
    string $ward_cd,
    callable $on_miss,
    int $ttl_seconds = 300
): array {
    $label_key = $label ?? '';
    $cached = cache_get($type, $ward_cd, $label_key, $ttl_seconds);

    if ($cached !== null) {
        error_log(ucfirst($type) . " [" . ($label ?? 'cohort') . "] loaded from cache.");
        return $cached;
    }

    error_log(ucfirst($type) . " [" . ($label ?? 'cohort') . "] cache expired or missing. Fetching...");
    $data = $on_miss();
    cache_set($type, $ward_cd, $data, $label_key);
    return $data;
}
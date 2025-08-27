<?php
// File: style_manager_utils.php

require_once 'sqlite_utils.php';

/**
 * Persist a single style change into the database.
 *
 * @param string $styleKey  E.g. "button", "alert::before"
 * @param string $css       The CSS text to save
 * @return bool             True on success
 */
function saveDashboardStyle(string $styleKey, string $css): bool {
    $pdo    = connectToSQLite();
    $column = 'style_definition';
    $base   = $styleKey;

    if (str_ends_with($styleKey, '::before')) {
        $column = 'css_before';
        $base   = substr($styleKey, 0, -8);
    } elseif (str_ends_with($styleKey, '::after')) {
        $column = 'css_after';
        $base   = substr($styleKey, 0, -7);
    }

    $stmt = $pdo->prepare("
        UPDATE dashboard_style_defs 
        SET {$column} = :css 
        WHERE style_name   = :name
    ");
    return $stmt->execute([
        ':css'  => $css,
        ':name' => $base
    ]);
}


function previewDashboardStyleImport(array $parsed): array {
    return previewDashboardStyleDiff($parsed, 'from CSS file');
}

function previewDashboardStyleExport(): array {
    $css = generateDashboardCSS();
    $parsed = parseDashboardStylesFromCSS($css);
    return previewDashboardStyleDiff($parsed, 'to CSS file');
}

function previewDashboardStyleDiff(array $parsed, string $directionLabel): array {
    $pdo = connectToSQLite();

    $stmtMain   = $pdo->prepare("SELECT style_definition FROM dashboard_style_defs WHERE style_name = :name");
    $stmtBefore = $pdo->prepare("SELECT css_before FROM dashboard_style_defs WHERE style_name = :name");
    $stmtAfter  = $pdo->prepare("SELECT css_after FROM dashboard_style_defs WHERE style_name = :name");

    $lines = [];
    $count = 0;
    $hasChanges = false;

    foreach ($parsed as $style => $value) {
        try {
            $type = null;
            $base = $style;
            $stmt = $stmtMain;

            if (str_ends_with($style, '::before')) {
                $type = 'before';
                $base = substr($style, 0, -8);
                $stmt = $stmtBefore;
            } elseif (str_ends_with($style, '::after')) {
                $type = 'after';
                $base = substr($style, 0, -7);
                $stmt = $stmtAfter;
            }

            $stmt->execute([':name' => $base]);
            $existing = $stmt->fetchColumn();

            $v1 = normalizeCSS($existing ?? '');
            $v2 = normalizeCSS($value);

            if ($existing === false) {
                $label = $type ? "New ($type): $base" : "New: $base";
                $lines[] = "• $label";
                $hasChanges = true;
            } elseif ($v1 !== $v2) {
                $label = $type ? "Update ($type): $base" : "Update: $base";
                $lines[] = "• $label";
                $hasChanges = true;
            }
        } catch (Throwable $e) {
            error_log("Preview error for style $style: " . $e->getMessage());
        }

        $count++;
    }

    if ($count === 0) {
        return ["No styles found to compare.", false, 0];
    }

    $out = "Previewing changes $directionLabel\n\n";
    $out .= $hasChanges ? implode("\n", $lines) : "✓ All styles match.";
    $out .= "\n\nTotal styles: $count\n";

    return [$out, $hasChanges, $count];
}


// Format individual CSS blocks
function format_style_block(string $selector, string $definition): string {
    $rules = explode(';', $definition);
    $formatted = array_filter(array_map('trim', $rules));
    $safe_selector = preg_replace('/[^a-zA-Z0-9_-]/', '', $selector);
    return ".$safe_selector {\n  " . implode(";\n  ", $formatted) . ";\n}\n";
}

function normalizeCSS(string $css): string {
    // Remove newlines and extra whitespace around semicolons
    $css = trim(preg_replace('/\s*[\r\n]+\s*/', ' ', $css));
    $css = preg_replace('/\s*;\s*/', '; ', $css);
    return rtrim($css, ';');
}

function parseDashboardStylesFromCSS(string $css): array {
    // Remove @keyframes blocks entirely
    $css = preg_replace('/@keyframes\s+[a-zA-Z0-9_-]+\s*\{[^}]*\}/s', '', $css);

    $parsed = [];

    // Match all style blocks including pseudo-elements
    preg_match_all('/\.([a-zA-Z0-9_-]+)(::[a-zA-Z-]+)?\s*\{([^}]*)\}/', $css, $matches, PREG_SET_ORDER);

    foreach ($matches as $match) {
        $class = $match[1];
        $pseudo = $match[2] ?? '';
        $body = normalizeCSS($match[3]);

        $key = $class . $pseudo;
        $parsed[$key] = $body;
    }

    return $parsed;
}

/**
 * Check if a style exists in the database.
 *
 * @param string $name The style class name to check.
 * @return bool        True if the style exists.
 */
function styleExists(string $name): bool {
    $pdo = connectToSQLite();
    $stmt = $pdo->prepare("SELECT 1 FROM dashboard_style_defs WHERE style_name = :name");
    $stmt->execute([':name' => $name]);
    return (bool) $stmt->fetchColumn();
}

function createDashboardStyle(string $name): bool {
    $pdo = connectToSQLite();
    $stmt = $pdo->prepare("
      INSERT INTO dashboard_style_defs 
        (style_name, style_definition, css_before, css_after)
      VALUES
        (:name, '', '', '')
    ");
    return $stmt->execute([':name' => $name]);
}


function generateDashboardCSS(): string {
    $pdo = connectToSQLite();

    $query = "SELECT style_name, style_definition, css_before, css_after FROM dashboard_style_defs";
    $stmt = $pdo->query($query);
    $styles = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $animationNames = [];
    $css = "/* Auto-generated dashboard styles: " . date('c') . " */\n\n";

    foreach ($styles as $style) {
        $styleName = trim($style['style_name']);
        $definition = trim($style['style_definition'] ?? '');
        $cssBefore  = trim($style['css_before'] ?? '');
        $cssAfter   = trim($style['css_after'] ?? '');

        file_put_contents(__DIR__ . '/debug_css.log', "=== $styleName ===\n", FILE_APPEND);
        file_put_contents(__DIR__ . '/debug_css.log', "DEF: [$definition]\n", FILE_APPEND);
        file_put_contents(__DIR__ . '/debug_css.log', "BEF: [$cssBefore]\n", FILE_APPEND);
        file_put_contents(__DIR__ . '/debug_css.log', "AFT: [$cssAfter]\n", FILE_APPEND);

        if ($styleName === '') continue;

        if (stripos($styleName, 'keyframes_') === 0) {
            error_log("Skipping .{$styleName} (invalid keyframes class)");
            continue;
        }

        if (preg_match_all('/animation(?:-name)?\s*:\s*([a-zA-Z0-9_-]+)/', $definition, $matches)) {
            foreach ($matches[1] as $name) {
                $animationNames[$name] = true;
            }
        }

        if ($definition !== '') {
            $css .= ".$styleName {\n  $definition\n}\n\n";
        }

        if ($cssBefore !== '') {
            $css .= ".$styleName::before {\n  $cssBefore\n}\n\n";
        }

        if ($cssAfter !== '') {
            $css .= ".$styleName::after {\n  $cssAfter\n}\n\n";
        }
    }

    $css .= generateKeyframesCSS(array_keys($animationNames));

    return $css;
}

function saveDashboardCSS(string $path): void {
    $css = generateDashboardCSS();
    file_put_contents($path, $css);
}


// function generateKeyframesCSS(array $animationNames): string {
//     $css = '';

//     foreach ($animationNames as $anim) {
//         $safeAnim = preg_replace('/[^a-zA-Z0-9_-]/', '', $anim);

//         $css .= <<<CSS
//         @keyframes $safeAnim {
//         0%, 100% {
//             filter: drop-shadow(0 0 0 rgba(255, 0, 0, 0));
//         }
//         50% {
//             filter: drop-shadow(0 0 10px red);
//         }
//         }

//     CSS;    
//     }

//     return $css;
// }

function generateKeyframesCSS(array $animationNames): string {
    $css = '';
    $seen = [];
    foreach ($animationNames as $anim) {
        $safeAnim = preg_replace('/[^a-zA-Z0-9_-]/', '', $anim);
        if ($safeAnim === '' || isset($seen[$safeAnim])) continue;
        $seen[$safeAnim] = true;

        $css .= "@keyframes $safeAnim {\n"
                . "  0%,100% { filter: drop-shadow(0 0 0 currentColor); }\n"
                . "  50%     { filter: drop-shadow(0 0 6px currentColor); }\n"
                . "}\n\n";
    }
    return $css;
}
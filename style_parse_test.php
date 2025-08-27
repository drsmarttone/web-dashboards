<?php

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

// Example usage:
$css = <<<CSS
.icon_warning::before {
  content: "⚠ ";
  color: #ffc107;
  font-size: 16px;
  font-weight: bold;
}

.yellow {
  background-color: #FFC107;
  color: black;
  text-align: center;
  padding: 4px 8px;
}
CSS;

$parsed = parseDashboardStylesFromCSS($css);
print_r($parsed);
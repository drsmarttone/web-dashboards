<?php
$filename = $_GET['file'] ?? '';
if (empty($filename)) {
    http_response_code(400);
    die('No file specified');
}

$safe_filename = basename($filename);
$filepath = __DIR__ . '/generated_csv/' . $safe_filename;

if (!file_exists($filepath)) {
    http_response_code(404);
    die('File not found');
}

if (pathinfo($filepath, PATHINFO_EXTENSION) !== 'csv') {
    http_response_code(403);
    die('Invalid file type');
}

header('Content-Type: text/csv');
header('Content-Disposition: attachment; filename="' . $safe_filename . '"');
header('Content-Length: ' . filesize($filepath));
readfile($filepath);
?>
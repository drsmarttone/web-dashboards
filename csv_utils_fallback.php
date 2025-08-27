<?php
// Basic CSV functions when League CSV is not available
function generateCSVPreviewFallback($template_id, $limit = 5) {
    return ["success" => false, "error" => "League CSV required for full functionality"];
}
?>
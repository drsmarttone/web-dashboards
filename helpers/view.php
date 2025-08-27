<?php

// helpers/view.php

function view($file, $vars = []) {
    extract($vars);
    // If $file is an absolute path, use it directly; otherwise, prepend the views directory
    if (!str_starts_with($file, '/')) {
        $file = __DIR__ . '/../views/' . $file;
    }
    include $file;
}
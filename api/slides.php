<?php
// Lists the images in assets/login-slides/ for the login screen slideshow.
header('Content-Type: application/json');
$dir = __DIR__ . '/../assets/login-slides/';
$files = [];
foreach (glob($dir . '*.{jpg,jpeg,png,webp,JPG,JPEG,PNG,WEBP}', GLOB_BRACE) ?: [] as $f) {
    $files[] = 'assets/login-slides/' . rawurlencode(basename($f));
}
sort($files, SORT_NATURAL | SORT_FLAG_CASE);
echo json_encode(['ok' => true, 'slides' => $files]);

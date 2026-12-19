<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$index = file_get_contents($root . '/public/index.php');
$bootstrap = file_get_contents($root . '/app/bootstrap.php');
$css = file_get_contents($root . '/public/assets/dreams.css');

$checks = [
    'front controller exists' => is_string($index) && str_contains($index, "require dirname(__DIR__) . '/app/bootstrap.php'"),
    'registration route exists' => is_string($index) && str_contains($index, "if (\$path === '/register')"),
    'login route exists' => is_string($index) && str_contains($index, "if (\$path === '/login')"),
    'logout is POST-only' => is_string($index) && str_contains($index, "if (\$path === '/logout')") && str_contains($index, "header('Allow: POST')"),
    'CSRF validation used on forms' => is_string($index) && substr_count($index, 'verifyCsrfToken') >= 3,
    'bootstrap initializes storage and session' => is_string($bootstrap) && str_contains($bootstrap, 'new JsonFileStore') && str_contains($bootstrap, 'new WebSession'),
    'stylesheet exists' => is_string($css) && strlen($css) > 100,
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo "All Dreams web route checks passed.\n";

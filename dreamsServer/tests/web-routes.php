<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$index = file_get_contents($root . '/public/index.php');
$bootstrap = file_get_contents($root . '/app/bootstrap.php');
$css = file_get_contents($root . '/public/assets/dreams.css');
$repository = file_get_contents($root . '/app/Repository/PlacenameRepository.php');

$checks = [
    'front controller exists' => is_string($index) && str_contains($index, "require dirname(__DIR__) . '/app/bootstrap.php'"),
    'registration route exists' => is_string($index) && str_contains($index, "if (\$path === '/register')"),
    'login route exists' => is_string($index) && str_contains($index, "if (\$path === '/login')"),
    'logout is POST-only' => is_string($index) && str_contains($index, "if (\$path === '/logout')") && str_contains($index, "header('Allow: POST')"),
    'CSRF validation used on forms' => is_string($index) && substr_count($index, 'verifyCsrfToken') >= 3,
    'placename manager route exists' => is_string($index) && str_contains($index, "if (\$user !== null && \$path === '/placenames')"),
    'placename create and edit routes exist' => is_string($index) && str_contains($index, "'/placenames/new'") && str_contains($index, '/edit'),
    'placename deletion uses POST' => is_string($index) && str_contains($index, '/delete') && str_contains($index, "header('Allow: POST')"),
    'bootstrap initializes placename repository' => is_string($bootstrap) && str_contains($bootstrap, 'new PlacenameRepository'),
    'place name availability endpoint calls repository availability check' => is_string($index) && str_contains($index, '$placenames->isNameAvailable($name)'),
    'editor displays conditional thumbnail requirement and inline field labels' => is_string($index) && str_contains($index, 'thumbnail-required-indicator') && str_contains($index, 'field-label'),
    'editor describes optional landing path format' => is_string($index) && str_contains($index, '(Format: /x,y,z/x,y,z,w) If left null, Dreams will use the default landing path from the JSON.') && !str_contains($index, 'placeholder="/x,y,z/x,y,z,w"'),
    'welcome headline is reduced by ten percent' => is_string($css) && str_contains($css, 'clamp(2.25rem, 6.3vw, 4.05rem)'),
    'editor checkbox is aligned horizontally' => is_string($css) && str_contains($css, '.placename-form .checkbox-label { display:flex; flex-direction:row;'),
    'repository validates canonical paths' => is_string($repository) && str_contains($repository, 'normalizePath') && str_contains($repository, '16000'),
    'authenticated home is the Places dashboard' => is_string($index) && str_contains($index, "listByAuthor((int)\$user['id'])") && str_contains($index, 'class="dashboard-section places-section" open'),
    'Account section is collapsed by default' => is_string($index) && str_contains($index, 'class="dashboard-section account-section"><summary>Account</summary>'),
    'welcome page uses the new Dreams tagline' => is_string($index) && str_contains($index, 'Your serverless worlds are like dreams.<br>Make them navigable.'),
    'welcome page describes Dreams as a discovery and navigation system' => is_string($index) && str_contains($index, 'Dreams is a serverless worlds discovery and navigation system for Overte.'),
    'account dashboard labels the section Serverless places' => is_string($index) && str_contains($index, '<span>Serverless places</span>'),
    'Places section offers serverless place creation' => is_string($index) && str_contains($index, 'Add a serverless place'),
    'empty Places state has no first-Dream prompt' => is_string($index) && str_contains($index, 'No places have been added yet.') && !str_contains($index, 'Add your first Dream'),
    'stylesheet provides 200px brand and dashboard layout' => is_string($css) && str_contains($css, 'width: 200px;') && str_contains($css, '.dashboard-section'),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo "All Dreams web route checks passed.\n";

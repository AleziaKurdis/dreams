<?php

declare(strict_types=1);

$root = dirname(__DIR__);
$index = file_get_contents($root . '/public/index.php');
$bootstrap = file_get_contents($root . '/app/bootstrap.php');
$css = file_get_contents($root . '/public/assets/dreams.css');
$repository = file_get_contents($root . '/app/Repository/PlacenameRepository.php');
$navigation = file_get_contents($root . '/app/Navigation/NavigationProvider.php');

$checks = [
    'navigation provider is loaded by bootstrap' => is_string($bootstrap) && str_contains($bootstrap, "Navigation/NavigationProvider.php"),
    'Dream URLs are routed after application routes' => is_string($index) && str_contains($index, 'NavigationProvider::parseRequestPath') && strpos($index, 'NavigationProvider::parseRequestPath') > strpos($index, "if (\$user !== null && \$path === '/account/edit')"),
    'navigation provider validates source HTTPS URLs and pins validated DNS' => is_string($navigation) && str_contains($navigation, 'CURLOPT_RESOLVE') && str_contains($navigation, 'CURLOPT_SSL_VERIFYPEER') && str_contains($navigation, 'CURLOPT_FOLLOWLOCATION => false') && str_contains($navigation, 'MAX_RESPONSE_BYTES'),
    'navigation provider only overrides Paths slash landing string' => is_string($navigation) && str_contains($navigation, "array_key_exists('/', \$document['Paths'])") && str_contains($navigation, "\$document['Paths']['/'] = \$destination"),
    'Dream URL navigation resolves private and public places and returns JSON' => is_string($index) && str_contains($index, "\$place = \$placenames->findByName(\$navigationRequest['name'])") && str_contains($index, 'if ($place === null)') && str_contains($index, 'NavigationProvider::provide'),
    'front controller exists' => is_string($index) && str_contains($index, "require dirname(__DIR__) . '/app/bootstrap.php'"),
    'public Dreams API is GET-only and returns JSON' => is_string($index) && str_contains($index, "if (\$path === '/api/v1/dreams')") && str_contains($index, "header('Allow: GET')") && str_contains($index, 'Content-Type: application/json; charset=utf-8'),
    'public Dreams API filters private places and maps public fields' => is_string($index) && str_contains($index, "!\$isPublic") && str_contains($index, "'thumbnailUrl'") && str_contains($index, "'authorImageUrl'") && str_contains($index, "'dreamUrl'"),
    'public Dreams API does not expose source JSON URL or private account fields' => is_string($index) && str_contains($index, "'author' => (string)(\$author['displayName']") && !str_contains(substr($index, strpos($index, "if (\$path === '/api/v1/dreams')"), strpos($index, "if (\$path === '/register')") - strpos($index, "if (\$path === '/api/v1/dreams')")), 'serverlessJsonURL'),
    'placename repository can list all places for public discovery' => is_string(file_get_contents($root . '/app/Repository/PlacenameRepository.php')) && str_contains(file_get_contents($root . '/app/Repository/PlacenameRepository.php'), 'public function listAll(): array'),
    'public Dreams API retrieves authors through public profile repository method' => is_string($index) && str_contains($index, '$users->publicProfilesById()') && is_string(file_get_contents($root . '/app/Repository/UserRepository.php')) && str_contains(file_get_contents($root . '/app/Repository/UserRepository.php'), 'public function publicProfilesById(): array'),
    'registration route exists' => is_string($index) && str_contains($index, "if (\$path === '/register')"),
    'login route exists' => is_string($index) && str_contains($index, "if (\$path === '/login')"),
    'logout is POST-only' => is_string($index) && str_contains($index, "if (\$path === '/logout')") && str_contains($index, "header('Allow: POST')"),
    'CSRF validation used on forms' => is_string($index) && substr_count($index, 'verifyCsrfToken') >= 3,
    'live place-name availability endpoint calls repository check' => is_string($index) && str_contains($index, "'/placenames/name-availability'") && str_contains($index, 'isNameAvailable($name)'),
    'place-name feedback reserves its initial line' => is_string($index) && str_contains($index, 'aria-live="polite">&nbsp;</span>'),
    'placename repository persists public visibility boolean' => is_string($repository) && str_contains($repository, "'publicVisible' => \$publicVisible"),
    'thumbnail is optional regardless of public visibility in create and edit forms' => is_string($index) && str_contains($index, 'Thumbnail (HTTPS, optional)') && !str_contains($index, 'thumbnail.required=') && !str_contains($index, 'thumbnail-required-indicator'),
    'edit updates preserve stored place name without validating submitted name' => is_string($repository) && str_contains($repository, "validatedFields(\$input, (string)(\$existing['name'] ?? ''), false)"),
    'place-name character guidance uses concise wording' => is_string($index) && str_contains($index, 'Accepted characters: A-Z a-z 0-9 - _ ~ . (no space)'),
    'existing place-name feedback uses warm amber styling' => is_string($css) && str_contains($css, 'color: #e6a04b;'),
    'reserved application and private-directory placenames are rejected and unavailable' => is_string($repository) && str_contains($repository, "'application'") && str_contains($repository, "'app'") && str_contains($repository, "'config'") && str_contains($repository, "'tests'") && str_contains($repository, "'docs'") && str_contains($repository, 'That placename is reserved by Dreams.') && is_string($navigation) && str_contains($navigation, "'app'") && str_contains($navigation, "'config'") && str_contains($navigation, "'tests'") && str_contains($navigation, "'docs'"),
    'place-name field documents and enforces URL-safe characters' => is_string($index) && str_contains($index, 'A-Za-z0-9._~-') && is_string($repository) && str_contains($repository, 'A-Za-z0-9._~-'),
    'empty landing path is accepted as null' => is_string($repository) && str_contains($repository, "if (\$path === '')") && str_contains($repository, 'private function normalizePath(string $path): ?string'),
    'repository provides live place-name availability check' => is_string($repository) && str_contains($repository, 'public function isNameAvailable(string $name): bool'),
    'create and edit form Cancel link uses inverse button styling' => is_string($index) && str_contains($index, 'class="button secondary-button" href="/"'),
    'place editor checkbox is aligned horizontally' => is_string($css) && str_contains($css, '.placename-form .checkbox-label') && str_contains($css, 'align-items: center;'),
    'placename manager route exists' => is_string($index) && str_contains($index, "if (\$user !== null && \$path === '/placenames')"),
    'placename create and edit routes exist' => is_string($index) && str_contains($index, "'/placenames/new'") && str_contains($index, '/edit'),
    'placename deletion uses POST' => is_string($index) && str_contains($index, '/delete') && str_contains($index, "header('Allow: POST')"),
    'bootstrap initializes placename repository' => is_string($bootstrap) && str_contains($bootstrap, 'new PlacenameRepository'),
    'repository validates canonical paths' => is_string($repository) && str_contains($repository, 'normalizePath') && str_contains($repository, '16000'),
    'authenticated home is the Places dashboard' => is_string($index) && str_contains($index, "listByAuthor((int)\$user['id'])") && str_contains($index, 'class="dashboard-section places-section" open'),
    'Account section is renamed and collapsed by default' => is_string($index) && str_contains($index, 'class="dashboard-section account-section"><summary>Account informations</summary>'),
    'account summary displays avatar, username, email and Edit action' => is_string($index) && str_contains($index, 'class="account-avatar"') && str_contains($index, 'account-identity') && str_contains($index, 'account-email') && str_contains($index, 'href="/account/edit">Edit</a>'),
    'account editor route uses CSRF-protected profile update' => is_string($index) && str_contains($index, "if (\$user !== null && \$path === '/account/edit')") && str_contains($index, 'verifyCsrfToken') && str_contains($index, 'updateProfile'),
    'account editor validates display name, image URL and email' => is_string($index) && str_contains($index, 'maxlength="72"') && str_contains($index, 'square image (1:1 ratio)') && str_contains($index, 'type="email"'),
    'account avatar is displayed as a 32px round image' => is_string($css) && str_contains($css, 'width:32px; height:32px; border-radius:50%'),
    'user repository updates profile without changing username or password' => is_string(file_get_contents($root . '/app/Repository/UserRepository.php')) && str_contains(file_get_contents($root . '/app/Repository/UserRepository.php'), 'public function updateProfile'),
    'account deletion is POST-only, CSRF-protected and removes places before account' => is_string($index) && str_contains($index, "if (\$user !== null && \$path === '/account/delete')") && str_contains($index, '$placenames->deleteByAuthor($accountId)') && str_contains($index, '$users->deleteById($accountId)') && str_contains($index, 'ALL of your serverless places'),
    'repositories support account and owned-place deletion' => is_string(file_get_contents($root . '/app/Repository/PlacenameRepository.php')) && str_contains(file_get_contents($root . '/app/Repository/PlacenameRepository.php'), 'public function deleteByAuthor') && is_string(file_get_contents($root . '/app/Repository/UserRepository.php')) && str_contains(file_get_contents($root . '/app/Repository/UserRepository.php'), 'public function deleteById'),
    'place cards provide a copy dream URL action' => is_string($index) && str_contains($index, 'copy-dream-url-button') && str_contains($index, 'data-dream-url=') && str_contains($index, 'navigator.clipboard.writeText(url)'),
    'welcome page uses the new Dreams tagline' => is_string($index) && str_contains($index, 'Your serverless worlds are like dreams.<br>Make them navigable.'),
    'welcome page describes Dreams as a discovery and navigation system' => is_string($index) && str_contains($index, 'Dreams is a serverless worlds discovery and navigation system for Overte.'),
    'account dashboard labels the section Serverless places' => is_string($index) && str_contains($index, '<span>Serverless places</span>'),
    'Places section offers serverless place creation' => is_string($index) && str_contains($index, 'Add a serverless place'),
    'empty Places state has no first-Dream prompt' => is_string($index) && str_contains($index, 'No places have been added yet.') && !str_contains($index, 'Add your first Dream'),
    'places list shows public/private visibility and source JSON URL' => is_string($index) && str_contains($index, 'visibility-tag') && str_contains($index, 'serverlessJsonURL'),
    'places list displays Default path when no landing path is set' => is_string($index) && str_contains($index, 'Default path'),
    'place description is available as a Place Name tooltip' => is_string($index) && str_contains($index, "title=\"' . h(\$description) . '\""),
    'thumbnail opens an accessible 16:9 preview dialog' => is_string($index) && str_contains($index, 'thumbnail-dialog') && str_contains($css, 'aspect-ratio: 16 / 9;'),
    'Edit action uses the dark button style' => is_string($index) && str_contains($index, 'class="button edit-button"') && is_string($css) && str_contains($css, '.dream-actions .edit-button'),
    'stylesheet provides 200px brand and dashboard layout' => is_string($css) && str_contains($css, 'width: 200px;') && str_contains($css, '.dashboard-section'),
];

foreach ($checks as $label => $passed) {
    if (!$passed) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
}

echo "All Dreams web route checks passed.\n";

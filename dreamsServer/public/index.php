<?php

declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$session = $services['session'];
$users = $services['users'];
$placenames = $services['placenames'];

$session->start();

function h(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirectTo(string $path): never
{
    header('Location: ' . $path, true, 303);
    exit;
}

function renderPage(string $title, string $content): never
{
    $pageTitle = h($title);
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">';
    echo '<meta name="viewport" content="width=device-width, initial-scale=1">';
    echo '<title>' . $pageTitle . ' · Dreams</title>';
    echo '<link rel="stylesheet" href="/assets/dreams.css"></head><body>';
    echo '<main class="page">';
    echo '<header class="brand"><a href="/" aria-label="Dreams home"><img src="/assets/logo.png" alt="Dreams"></a></header>';
    echo '<div class="content-area">' . $content . '</div>';
    echo '<footer>Dreams · A world is only a URL away.</footer></main></body></html>';
    exit;
}

function csrfField(string $token): string
{
    return '<input type="hidden" name="csrf_token" value="' . h($token) . '">';
}

function requestPath(): string
{
    $path = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    return is_string($path) && $path !== '' ? rtrim($path, '/') ?: '/' : '/';
}

function placenameForm(array $record, string $action, string $csrfToken, string $buttonLabel, bool $isCreate): string
{
    $title = $isCreate ? 'Create a serverless place' : 'Edit place';
    $content = '<section class="card manager-card"><p class="eyebrow">PLACES</p><h1>' . h($title) . '</h1>';
    $content .= '<p class="intro">Describe your place and choose where visitors will arrive.</p>';
    $content .= '<form method="post" action="' . h($action) . '" class="placename-form">' . csrfField($csrfToken);
    if ($isCreate) {
        $content .= '<label><span class="field-label">Place Name <span class="required-indicator">*</span></span><input id="place-name" name="name" maxlength="80" required autocomplete="off" data-availability-url="/placenames/name-availability" value="' . h((string)($record['name'] ?? '')) . '"><span id="place-name-feedback" class="field-feedback" aria-live="polite">&nbsp;</span></label>';
    } else {
        $content .= '<label><span class="field-label">Place Name</span><input value="' . h((string)($record['name'] ?? '')) . '" disabled><span class="field-help">Place names cannot be changed after creation. You can delete this place if needed.</span></label>';
    }
    $content .= '<label><span class="field-label">Description</span><textarea name="description" maxlength="1024" rows="4">' . h((string)($record['description'] ?? '')) . '</textarea><span class="field-help">Maximum 1024 characters.</span></label>';
    $isPublic = !array_key_exists('publicVisible', $record) || (bool)$record['publicVisible'];
    $content .= '<input type="hidden" name="publicVisible" value="0"><label class="checkbox-label"><input id="public-visible" type="checkbox" name="publicVisible" value="1"' . ($isPublic ? ' checked' : '') . '> <span>Visible publicly in Dreams application</span></label>';
    $content .= '<label><span class="field-label">Thumbnail (HTTPS)</span><input type="url" name="image" placeholder="https://example.com/image.jpg" value="' . h((string)($record['image'] ?? '')) . '"></label>';
    $content .= '<label><span class="field-label">Serverless world JSON URL (HTTPS) <span class="required-indicator">*</span></span><input type="url" name="serverlessJsonURL" required placeholder="https://example.com/world.json" value="' . h((string)($record['serverlessJsonURL'] ?? '')) . '"></label>';
    $content .= '<label><span class="field-label">Landing path</span><input name="path" value="' . h((string)($record['path'] ?? '')) . '"><span class="field-help">(Format: /x,y,z/x,y,z,w) If left null, Dreams will use the default landing path from the JSON.</span></label>';
    $content .= '<p class="field-help">Position: three coordinates from -16000 to 16000. Orientation: four quaternion values. The quaternion is normalized when saved.</p>';
    $content .= '<div class="form-actions"><button type="submit">' . h($buttonLabel) . '</button><a class="button secondary-button" href="/">Cancel</a></div></form></section>';

    if ($isCreate) {
        $content .= '<script>\n(function () {
 const input=document.getElementById("place-name"), feedback=document.getElementById("place-name-feedback");
 if(!input||!feedback)return;
 let timer=null, controller=null, available=null;
 input.addEventListener("input",function(){
  clearTimeout(timer); if(controller)controller.abort(); available=null;
  input.classList.remove("field-invalid","field-valid"); feedback.innerHTML="&nbsp;";
  const value=input.value.trim(); if(!value)return;
  if(!/^[A-Za-z0-9._~-]+$/.test(value)){
   available=false;
   input.classList.add("field-invalid");
   feedback.textContent="Accepted characters: A-Z a-z 0-9 - _ ~ . (no space)";
   feedback.classList.add("feedback-error");
   return;
  }
  timer=setTimeout(async function(){
   controller=new AbortController();
   try{
    const response=await fetch(input.dataset.availabilityUrl+"?name="+encodeURIComponent(value),{headers:{"Accept":"application/json"},signal:controller.signal});
    if(!response.ok)throw new Error("Availability request failed.");
    const result=await response.json(); if(input.value.trim()!==value)return;
    available=result.available===true;
    input.classList.toggle("field-invalid",!available); input.classList.toggle("field-valid",available);
    feedback.textContent=available?"This name is available.":"This name is already in use.";
    feedback.classList.toggle("feedback-error",!available); feedback.classList.toggle("feedback-success",available);
   }catch(error){if(error.name!=="AbortError"){available=null;feedback.textContent="Availability could not be checked; the name will be validated when saved.";}}
  },250);
 });
 input.form.addEventListener("submit",function(event){if(available===false){event.preventDefault();input.focus();}});
})();
';
    }
    $content .= '</script>';
    return $content;
}

$path = requestPath();
$rawRequestPath = parse_url((string)($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$rawRequestPath = is_string($rawRequestPath) ? $rawRequestPath : '/';
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$user = $session->currentUser();

if ($path === '/api/v1/dreams') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: public, max-age=60');

    if ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        header('Cache-Control: no-store');
        echo json_encode(['error' => 'Method not allowed.'], JSON_THROW_ON_ERROR);
        exit;
    }

    try {
        $host = (string)($_SERVER['SERVER_NAME'] ?? '');
        if ($host === '' || preg_match('/\\A(?=.{1,253}\\z)[A-Za-z0-9.-]+\\z/D', $host) !== 1) {
            throw new RuntimeException('Invalid server host.');
        }
        $scheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $baseUrl = $scheme . '://' . strtolower($host);

        $allUsers = $users->publicProfilesById();

        $dreams = [];
        foreach ($placenames->listAll() as $place) {
            $isPublic = !array_key_exists('publicVisible', $place) || (bool)$place['publicVisible'];
            if (!$isPublic) {
                continue;
            }

            $author = $allUsers[(int)($place['authorID'] ?? 0)] ?? null;
            if ($author === null) {
                continue;
            }

            $name = (string)($place['name'] ?? '');
            $dreams[] = [
                'name' => $name,
                'description' => (string)($place['description'] ?? ''),
                'thumbnailUrl' => (string)($place['image'] ?? ''),
                'author' => (string)($author['displayName'] ?? ''),
                'authorImageUrl' => (string)($author['profileImageURL'] ?? ''),
                'dreamUrl' => $baseUrl . '/' . rawurlencode($name),
            ];
        }

        echo json_encode($dreams, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    } catch (Throwable $exception) {
        error_log('Dreams public API failed: ' . $exception->getMessage());
        http_response_code(500);
        header('Cache-Control: no-store');
        echo json_encode(['error' => 'Unable to retrieve Dreams at this time.'], JSON_THROW_ON_ERROR);
    }
    exit;
}


if ($path === '/logout') {
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1><p>Sign-out must be submitted using the form.</p><a href="/">Return home</a></section>');
    }
    if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/">Return home</a></section>');
    }
    $session->logout();
    redirectTo('/');
}

if ($path === '/register') {
    if ($user !== null) {
        redirectTo('/');
    }

    $error = '';
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            $error = 'Your form session expired. Please try again.';
        } else {
            try {
                $users->create([
                    'displayName' => (string)($_POST['displayName'] ?? ''),
                    'username' => (string)($_POST['username'] ?? ''),
                    'email' => (string)($_POST['email'] ?? ''),
                    'password' => (string)($_POST['password'] ?? ''),
                ]);
                if (!$session->login((string)($_POST['username'] ?? ''), (string)($_POST['password'] ?? ''), (string)($_SERVER['REMOTE_ADDR'] ?? ''))) {
                    $session->logout();
                    redirectTo('/login?registered=1');
                }
                redirectTo('/');
            } catch (InvalidArgumentException $exception) {
                $error = $exception->getMessage();
            } catch (Throwable $exception) {
                error_log('Dreams registration failed: ' . $exception->getMessage());
                $error = 'We could not create your account right now. Please try again later.';
            }
        }
    }

    $content = '<section class="card"><h1>Create your account</h1><p class="intro">Join Dreams and start sharing worlds.</p>';
    if ($error !== '') {
        $content .= '<p class="error">' . h($error) . '</p>';
    }
    $content .= '<form method="post" action="/register">' . csrfField($session->csrfToken());
    $content .= '<label>Display name<input name="displayName" maxlength="80" required autocomplete="name" value="' . h((string)($_POST['displayName'] ?? '')) . '"></label>';
    $content .= '<label>Username<input name="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9][A-Za-z0-9_.-]{2,31}" required autocomplete="username" value="' . h((string)($_POST['username'] ?? '')) . '"></label>';
    $content .= '<label>Email address<input type="email" name="email" maxlength="254" required autocomplete="email" value="' . h((string)($_POST['email'] ?? '')) . '"></label>';
    $content .= '<label>Password<input type="password" name="password" minlength="12" required autocomplete="new-password"></label>';
    $content .= '<button type="submit">Create account</button></form>';
    $content .= '<p class="switch">Already registered? <a href="/login">Log in</a>.</p></section>';
    renderPage('Create account', $content);
}

if ($path === '/login') {
    if ($user !== null) {
        redirectTo('/');
    }

    $error = isset($_GET['registered']) ? 'Your account was created. Please log in.' : '';
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            $error = 'Your form session expired. Please try again.';
        } elseif ($session->login(
            (string)($_POST['username'] ?? ''),
            (string)($_POST['password'] ?? ''),
            (string)($_SERVER['REMOTE_ADDR'] ?? '')
        )) {
            redirectTo('/');
        } else {
            $error = 'Unable to log in with those credentials. Check them and try again.';
        }
    }

    $content = '<section class="card"><h1>Welcome back</h1><p class="intro">Log in to manage your worlds.</p>';
    if ($error !== '') {
        $content .= '<p class="notice">' . h($error) . '</p>';
    }
    $content .= '<form method="post" action="/login">' . csrfField($session->csrfToken());
    $content .= '<label>Username<input name="username" required autocomplete="username" value="' . h((string)($_POST['username'] ?? '')) . '"></label>';
    $content .= '<label>Password<input type="password" name="password" required autocomplete="current-password"></label>';
    $content .= '<button type="submit">Log in</button></form>';
    $content .= '<p class="switch">New to Dreams? <a href="/register">Create an account</a>.</p></section>';
    renderPage('Log in', $content);
}

if ($user !== null && $path === '/placenames/name-availability') {
    if ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['available' => false]);
        exit;
    }
    $name = trim((string)($_GET['name'] ?? ''));
    $available = $name !== ''
        && preg_match('/\\A[A-Za-z0-9._~-]+\\z/D', $name) === 1
        && $placenames->isNameAvailable($name);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode(['available' => $available], JSON_THROW_ON_ERROR);
    exit;
}

if ($user !== null && $path === '/placenames') {
    redirectTo('/');
}

if ($user !== null && $path === '/placenames/new') {
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/placenames/new">Try again</a></section>');
        }
        try {
            $placenames->create((int)$user['id'], $_POST);
            redirectTo('/?saved=1');
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Dreams placename creation failed: ' . $exception->getMessage());
            $error = 'We could not save this place right now. Please try again.';
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1></section>');
    }
    $content = '';
    if (isset($error)) {
        $content .= '<p class="error">' . h($error) . '</p>';
    }
    $content .= placenameForm($_POST, '/placenames/new', $session->csrfToken(), 'Create place', true);
    renderPage('Add a serverless place', $content);
}

if ($user !== null && preg_match('#\A/placenames/([1-9][0-9]*)/edit\z#D', $path, $matches)) {
    $id = (int)$matches[1];
    $record = $placenames->findById($id);
    if ($record === null || (int)$record['authorID'] !== (int)$user['id']) {
        http_response_code(404);
        renderPage('Place not found', '<section class="card"><h1>Dream not found</h1><p>This place does not exist.</p><a href="/placenames">Back to Places</a></section>');
    }
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/placenames">Back to your Dreams</a></section>');
        }
        try {
            $placenames->update($id, (int)$user['id'], $_POST);
            redirectTo('/placenames?saved=1');
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
            $record = array_merge($record, $_POST);
        } catch (Throwable $exception) {
            error_log('Dreams placename update failed: ' . $exception->getMessage());
            $error = 'We could not update this place right now. Please try again.';
            $record = array_merge($record, $_POST);
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1></section>');
    }
    $content = isset($error) ? '<p class="error">' . h($error) . '</p>' : '';
    $content .= placenameForm($record, '/placenames/' . $id . '/edit', $session->csrfToken(), 'Save changes', false);
    renderPage('Edit place', $content);
}

if ($user !== null && preg_match('#\A/placenames/([1-9][0-9]*)/delete\z#D', $path, $matches)) {
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1><a href="/placenames">Back to your Dreams</a></section>');
    }
    if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        renderPage('Request expired', '<section class="card"><h1>Request expired</h1><a href="/placenames">Back to your Dreams</a></section>');
    }
    try {
        $placenames->delete((int)$matches[1], (int)$user['id']);
        redirectTo('/?deleted=1');
    } catch (Throwable $exception) {
        error_log('Dreams placename deletion failed: ' . $exception->getMessage());
        http_response_code(404);
        renderPage('Dream not found', '<section class="card"><h1>Dream not found</h1><a href="/placenames">Back to your Dreams</a></section>');
    }
}

if ($user !== null && $path === '/account/delete') {
    if ($method !== 'POST') {
        http_response_code(405);
        header('Allow: POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1><a href="/">Return to your account</a></section>');
    }
    if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
        http_response_code(403);
        renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/">Return to your account</a></section>');
    }
    try {
        $accountId = (int)$user['id'];
        $placenames->deleteByAuthor($accountId);
        $users->deleteById($accountId);
        $session->logout();
        redirectTo('/?accountDeleted=1');
    } catch (Throwable $exception) {
        error_log('Dreams account deletion failed: ' . $exception->getMessage());
        http_response_code(500);
        renderPage('Account deletion failed', '<section class="card"><h1>Account deletion failed</h1><p>We could not completely delete your account. Please contact support before trying again.</p><a href="/">Return home</a></section>');
    }
}

if ($user !== null && $path === '/account/edit') {
    $account = $users->findById((int)$user['id']);
    if ($account === null) {
        $session->logout();
        redirectTo('/');
    }

    $error = '';
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/">Return to your account</a></section>');
        }
        try {
            $users->updateProfile((int)$user['id'], $_POST);
            redirectTo('/?accountSaved=1');
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
            $account = array_merge($account, $_POST);
        } catch (Throwable $exception) {
            error_log('Dreams account update failed: ' . $exception->getMessage());
            $error = 'We could not update your account right now. Please try again.';
            $account = array_merge($account, $_POST);
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1></section>');
    }

    $content = '<section class="card manager-card"><p class="eyebrow">YOUR ACCOUNT</p><h1>Edit account informations</h1>';
    $content .= '<p class="intro">Update your public profile and account email.</p>';
    if ($error !== '') {
        $content .= '<p class="error">' . h($error) . '</p>';
    }
    $content .= '<form method="post" action="/account/edit" class="account-form">' . csrfField($session->csrfToken());
    $content .= '<label><span class="field-label">Display name</span><input name="displayName" maxlength="72" required autocomplete="name" value="' . h((string)($account['displayName'] ?? '')) . '"><span class="field-help">Maximum 72 characters.</span></label>';
    $content .= '<label><span class="field-label">Profile image URL (HTTPS)</span><input type="url" name="profileImageURL" placeholder="https://example.com/profile.jpg" value="' . h((string)($account['profileImageURL'] ?? '')) . '"><span class="field-help">Use a square image (1:1 ratio). Leave empty for no profile image.</span></label>';
    $content .= '<label><span class="field-label">Email</span><input type="email" name="email" maxlength="254" required autocomplete="email" value="' . h((string)($account['email'] ?? '')) . '"></label>';
    $content .= '<div class="form-actions"><button type="submit">Save changes</button><a class="button secondary-button" href="/">Cancel</a></div></form></section>';
    renderPage('Edit account', $content);
}

// Dream URLs are handled after all application routes so reserved application paths win.
if ($path !== '/') {
    try {
        $navigationRequest = \Dreams\Navigation\NavigationProvider::parseRequestPath(
            $rawRequestPath,
            static fn (string $destination): string => $placenames->normalizeNavigationPath($destination)
        );
    } catch (InvalidArgumentException|RuntimeException $exception) {
        http_response_code(400);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Invalid Dream address.';
        exit;
    }

    if ($navigationRequest !== null) {
        if ($method !== 'GET') {
            http_response_code(405);
            header('Allow: GET');
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Method not allowed.';
            exit;
        }

        $place = $placenames->findByName($navigationRequest['name']);
        if ($place === null) {
            http_response_code(404);
            header('Content-Type: text/plain; charset=utf-8');
            echo 'Dream not found.';
            exit;
        }

        try {
            $destination = $navigationRequest['destination'] ?? ($place['path'] ?? null);
            $responseJson = \Dreams\Navigation\NavigationProvider::provide(
                (string)$place['serverlessJsonURL'],
                is_string($destination) && $destination !== '' ? $destination : null
            );
            header('Content-Type: application/json; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store');
            echo $responseJson;
        } catch (Throwable $exception) {
            error_log('Dream navigation failed: ' . $exception->getMessage());
            http_response_code(502);
            header('Content-Type: text/plain; charset=utf-8');
            header('Cache-Control: no-store');
            echo 'Unable to load this Dream right now.';
        }
        exit;
    }
}

if ($path !== '/') {
    if ($user === null && str_starts_with($path, '/placenames')) {
        redirectTo('/login');
    }
    http_response_code(404);
    renderPage('Page not found', '<section class="card"><h1>Page not found</h1><p>That Dreams page does not exist.</p><a href="/">Return home</a></section>');
}

if ($user !== null) {
    $records = $placenames->listByAuthor((int)$user['id']);
    $content = '<section class="dashboard-top"><div><p class="eyebrow">YOUR ACCOUNT</p><h1>Hello, ' . h($user['displayName']) . '.</h1></div>';
    $content .= '<form method="post" action="/logout">' . csrfField($session->csrfToken()) . '<button class="secondary" type="submit">Log out</button></form></section>';
    if (isset($_GET['accountSaved'])) {
        $content .= '<p class="notice">Your account information was saved.</p>';
    }
    $content .= '<details class="dashboard-section account-section"><summary>Account informations</summary>';
    $content .= '<div class="section-body"><div class="account-summary">';
    if ((string)($user['profileImageURL'] ?? '') !== '') {
        $content .= '<img class="account-avatar" src="' . h((string)$user['profileImageURL']) . '" alt="" width="32" height="32">';
    } else {
        $content .= '<span class="account-avatar account-avatar-placeholder" aria-hidden="true">✦</span>';
    }
    $content .= '<div class="account-identity"><strong>' . h((string)$user['displayName']) . '</strong><span class="muted">@' . h((string)($users->findById((int)$user['id'])['username'] ?? '')) . '</span></div>';
    $content .= '<span class="account-email">' . h((string)($users->findById((int)$user['id'])['email'] ?? '')) . '</span>';
    $content .= '<a class="button edit-button" href="/account/edit">Edit</a>';
    $content .= '<form class="account-delete-form" method="post" action="/account/delete" onsubmit="return confirm(\'Delete your account permanently? This will delete your account and ALL of your serverless places. This action cannot be undone.\')">' . csrfField($session->csrfToken()) . '<button class="danger-button" type="submit">Delete account</button></form>';
    $content .= '</div></div></details>';
    $content .= '<details class="dashboard-section places-section" open><summary><span>Serverless places</span><span class="section-count">' . count($records) . '</span></summary>';
    $content .= '<div class="section-body"><div class="places-toolbar"><p class="intro">Manage your serverless places.</p><a class="button" href="/placenames/new">Add a serverless place</a></div>';
    if (isset($_GET['saved'])) {
        $content .= '<p class="notice">Your place was saved.</p>';
    } elseif (isset($_GET['deleted'])) {
        $content .= '<p class="notice">Your place was deleted.</p>';
    }
    if ($records === []) {
        $content .= '<p class="empty-message">No places have been added yet.</p>';
    } else {
        $content .= '<div class="dream-list">';
        foreach ($records as $record) {
            $imageUrl = (string)($record['image'] ?? '');
            $description = (string)($record['description'] ?? '');
            $isPublic = !array_key_exists('publicVisible', $record) || (bool)$record['publicVisible'];
            $jsonUrl = (string)($record['serverlessJsonURL'] ?? '');
            $landingPath = (string)($record['path'] ?? '');

            $content .= '<article class="dream-item">';
            if ($imageUrl !== '') {
                $content .= '<button class="thumbnail-preview" type="button" data-preview-src="' . h($imageUrl) . '" data-preview-alt="' . h((string)$record['name']) . '" aria-label="Preview thumbnail for ' . h((string)$record['name']) . '"><img src="' . h($imageUrl) . '" alt="" loading="lazy"></button>';
            } else {
                $content .= '<div class="dream-placeholder">✦</div>';
            }
            $content .= '<div class="dream-details">';
            $content .= '<h2><span class="place-name" title="' . h($description) . '">' . h((string)$record['name']) . '</span> <span class="visibility-tag ' . ($isPublic ? 'public' : 'private') . '">' . ($isPublic ? 'Public' : 'Private') . '</span></h2>';
            $content .= '<p class="place-json-url"><a href="' . h($jsonUrl) . '" target="_blank" rel="noopener noreferrer">' . h($jsonUrl) . '</a></p>';
            $content .= '<p class="place-landing">' . ($landingPath !== '' ? h($landingPath) : 'Default path') . '</p>';
            $content .= '</div>';
            $dreamUrl = rtrim(((!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http') . '://' . (string)($_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? ''), '/') . '/' . rawurlencode((string)$record['name']);
            $content .= '<div class="dream-actions"><button class="copy-dream-url-button" type="button" data-dream-url="' . h($dreamUrl) . '">Copy dream url</button><a class="button edit-button" href="/placenames/' . (int)$record['id'] . '/edit">Edit</a><form method="post" action="/placenames/' . (int)$record['id'] . '/delete" onsubmit="return confirm(\'Delete this place? This cannot be undone.\')">' . csrfField($session->csrfToken()) . '<button class="danger-button" type="submit">Delete</button></form></div>';
            $content .= '</article>';
        }
        $content .= '</div>';
        $content .= '<dialog class="thumbnail-dialog" aria-label="Thumbnail preview"><div class="thumbnail-dialog-content"><button class="thumbnail-dialog-close" type="button" aria-label="Close preview">×</button><img src="" alt=""></div></dialog>';
        $content .= '<script>
(function () {
 document.querySelectorAll(".copy-dream-url-button").forEach(function(button){
  button.addEventListener("click",async function(){
   const url=button.dataset.dreamUrl||"";
   try {
    if(navigator.clipboard&&window.isSecureContext){await navigator.clipboard.writeText(url);}
    else {
     const field=document.createElement("textarea"); field.value=url;
     field.style.position="fixed"; field.style.opacity="0"; document.body.appendChild(field);
     field.select(); const copied=document.execCommand("copy"); field.remove();
     if(!copied) throw new Error("Clipboard copy failed");
    }
    const previous=button.textContent; button.textContent="Copied!";
    window.setTimeout(function(){button.textContent=previous;},1600);
   } catch(error) { window.prompt("Copy this dream URL:",url); }
  });
 });
 const dialog=document.querySelector(".thumbnail-dialog");
 if(!dialog)return;
 const preview=dialog.querySelector("img");
 document.querySelectorAll(".thumbnail-preview").forEach(function(button){
  button.addEventListener("click",function(){
   preview.src=button.dataset.previewSrc;
   preview.alt=button.dataset.previewAlt||"";
   dialog.showModal();
  });
 });
 dialog.querySelector(".thumbnail-dialog-close").addEventListener("click",function(){dialog.close();});
 dialog.addEventListener("click",function(event){if(event.target===dialog)dialog.close();});
 dialog.addEventListener("close",function(){preview.src="";preview.alt="";});
})();
</script>';
    }
    $content .= '</div></details>';

} else {
    $content = '<section class="hero"><p class="eyebrow">EXPLORE BEYOND THE ORDINARY</p><h1>Your serverless worlds are like dreams.<br>Make them navigable.</h1>';
    $content .= '<p class="intro">Dreams is a serverless worlds discovery and navigation system for Overte.</p>';
    $content .= '<div class="actions"><a class="button" href="/register">Create account</a><a class="button secondary-button" href="/login">Log in</a></div>';

    $installHost = strtolower((string)($_SERVER['SERVER_NAME'] ?? ''));
    if (preg_match('/\\A(?=.{1,253}\\z)[A-Za-z0-9.-]+\\z/D', $installHost) === 1) {
        $installScheme = (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') ? 'https' : 'http';
        $installScriptUrl = $installScheme . '://' . $installHost . '/application/dreamsApp.js';
        $content .= '<section class="install-card"><h2>Use Dreams inside Overte</h2>';
        $content .= '<p>Install the Dreams tablet application to discover and visit serverless worlds without leaving Overte.</p>';
        $content .= '<hr class="install-separator">';
        $content .= '<ol><li>In Overte, open <strong>Edit &gt; Running Scripts...</strong></li>';
        $content .= '<li>Click <strong>Load scripts</strong>, then click <strong>From URL</strong>.</li>';
        $content .= '<li><span>Enter this script URL:</span><div class="install-url-row">';
        $content .= '<code class="install-script-url" id="install-script-url">' . h($installScriptUrl) . '</code>';
        $content .= '<button class="copy-install-url" type="button" aria-label="Copy installation URL" title="Copy URL">';
        $content .= '<svg viewBox="0 0 24 24" aria-hidden="true"><rect x="8" y="8" width="12" height="12" rx="2"></rect><path d="M16 8V5a2 2 0 0 0-2-2H5a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h3"></path></svg></button>';
        $content .= '<span class="copy-install-status" aria-live="polite"></span></div></li></ol>';
        $content .= '<script>
(function () {
 const button = document.querySelector(".copy-install-url");
 const urlElement = document.getElementById("install-script-url");
 const status = document.querySelector(".copy-install-status");
 if (!button || !urlElement || !status) return;
 button.addEventListener("click", async function () {
  const url = urlElement.textContent.trim();
  try {
   if (navigator.clipboard && window.isSecureContext) {
    await navigator.clipboard.writeText(url);
   } else {
    const field = document.createElement("textarea");
    field.value = url;
    field.style.position = "fixed";
    field.style.opacity = "0";
    document.body.appendChild(field);
    field.select();
    const copied = document.execCommand("copy");
    field.remove();
    if (!copied) throw new Error("Clipboard copy failed");
   }
   status.textContent = "Copied!";
  } catch (error) {
   status.textContent = "Copy failed";
   window.prompt("Copy this installation URL:", url);
  }
  window.setTimeout(function () { status.textContent = ""; }, 2000);
 });
})();
</script></section>';
    }
    $content .= '</section>';
}
renderPage('Home', $content);

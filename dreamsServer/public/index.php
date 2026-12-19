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

function placenameForm(array $record, string $action, string $csrfToken, string $buttonLabel): string
{
    $content = '<section class="card manager-card"><p class="eyebrow">DREAM MANAGER</p><h1>' . h($buttonLabel === 'Create placename' ? 'Add a Dream' : 'Edit your Dream') . '</h1>';
    $content .= '<p class="intro">Describe your world and choose where visitors will arrive.</p>';
    $content .= '<form method="post" action="' . h($action) . '">' . csrfField($csrfToken);
    $content .= '<label>Placename<input name="name" maxlength="80" required value="' . h((string)($record['name'] ?? '')) . '"></label>';
    $content .= '<label>Description<textarea name="description" maxlength="2000" rows="4">' . h((string)($record['description'] ?? '')) . '</textarea></label>';
    $content .= '<label>Thumbnail image URL (HTTPS)<input type="url" name="image" placeholder="https://example.com/image.jpg" value="' . h((string)($record['image'] ?? '')) . '"></label>';
    $content .= '<label>Serverless world JSON URL (HTTPS)<input type="url" name="serverlessJsonURL" required placeholder="https://example.com/world.json" value="' . h((string)($record['serverlessJsonURL'] ?? '')) . '"></label>';
    $content .= '<label>Landing path<input name="path" required placeholder="/230,345,344/0,1,0,0" value="' . h((string)($record['path'] ?? '/0,0,0/0,0,0,1')) . '"></label>';
    $content .= '<p class="field-help">Position: three coordinates from -16000 to 16000. Orientation: four quaternion values. The quaternion is normalized when saved.</p>';
    $content .= '<div class="form-actions"><button type="submit">' . h($buttonLabel) . '</button><a class="text-link" href="/placenames">Cancel</a></div></form></section>';
    return $content;
}

$path = requestPath();
$method = strtoupper((string)($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$user = $session->currentUser();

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

if ($user !== null && $path === '/placenames') {
    if ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1><a href="/">Return home</a></section>');
    }
    $records = $placenames->listByAuthor((int)$user['id']);
    $content = '<section class="manager-heading"><div><p class="eyebrow">DREAM MANAGER</p><h1>Your Dreams</h1><p class="intro">Manage the worlds you have shared.</p></div><a class="button" href="/placenames/new">Add a Dream</a></section>';
    if (isset($_GET['saved'])) {
        $content .= '<p class="notice">Your Dream was saved.</p>';
    } elseif (isset($_GET['deleted'])) {
        $content .= '<p class="notice">Your Dream was deleted.</p>';
    }
    if ($records === []) {
        $content .= '<section class="empty-state"><h2>Your collection starts here.</h2><p>Add a placename to make one of your serverless worlds discoverable.</p><a class="button" href="/placenames/new">Add your first Dream</a></section>';
    } else {
        $content .= '<div class="dream-list">';
        foreach ($records as $record) {
            $content .= '<article class="dream-item">';
            if ((string)($record['image'] ?? '') !== '') {
                $content .= '<img src="' . h((string)$record['image']) . '" alt="" loading="lazy">';
            } else {
                $content .= '<div class="dream-placeholder">✦</div>';
            }
            $content .= '<div class="dream-details"><h2>' . h((string)$record['name']) . '</h2><p>' . h((string)($record['description'] ?? '')) . '</p><span class="muted">Landing: ' . h((string)$record['path']) . '</span></div>';
            $content .= '<div class="dream-actions"><a href="/placenames/' . (int)$record['id'] . '/edit">Edit</a><form method="post" action="/placenames/' . (int)$record['id'] . '/delete" onsubmit="return confirm(\'Delete this Dream? This cannot be undone.\')">' . csrfField($session->csrfToken()) . '<button class="danger-button" type="submit">Delete</button></form></div>';
            $content .= '</article>';
        }
        $content .= '</div>';
    }
    $content .= '<p class="back-link"><a href="/">← Back to your account</a></p>';
    renderPage('Your Dreams', $content);
}

if ($user !== null && $path === '/placenames/new') {
    if ($method === 'POST') {
        if (!$session->verifyCsrfToken((string)($_POST['csrf_token'] ?? ''))) {
            http_response_code(403);
            renderPage('Request expired', '<section class="card"><h1>Request expired</h1><p>Please return and try again.</p><a href="/placenames/new">Try again</a></section>');
        }
        try {
            $placenames->create((int)$user['id'], $_POST);
            redirectTo('/placenames?saved=1');
        } catch (InvalidArgumentException $exception) {
            $error = $exception->getMessage();
        } catch (Throwable $exception) {
            error_log('Dreams placename creation failed: ' . $exception->getMessage());
            $error = 'We could not save this Dream right now. Please try again.';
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
    $content .= placenameForm($_POST, '/placenames/new', $session->csrfToken(), 'Create placename');
    renderPage('Add a Dream', $content);
}

if ($user !== null && preg_match('#\A/placenames/([1-9][0-9]*)/edit\z#D', $path, $matches)) {
    $id = (int)$matches[1];
    $record = $placenames->findById($id);
    if ($record === null || (int)$record['authorID'] !== (int)$user['id']) {
        http_response_code(404);
        renderPage('Dream not found', '<section class="card"><h1>Dream not found</h1><p>This placename does not exist.</p><a href="/placenames">Back to your Dreams</a></section>');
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
            $error = 'We could not update this Dream right now. Please try again.';
            $record = array_merge($record, $_POST);
        }
    } elseif ($method !== 'GET') {
        http_response_code(405);
        header('Allow: GET, POST');
        renderPage('Method not allowed', '<section class="card"><h1>Method not allowed</h1></section>');
    }
    $content = isset($error) ? '<p class="error">' . h($error) . '</p>' : '';
    $content .= placenameForm($record, '/placenames/' . $id . '/edit', $session->csrfToken(), 'Save changes');
    renderPage('Edit a Dream', $content);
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
        redirectTo('/placenames?deleted=1');
    } catch (Throwable $exception) {
        error_log('Dreams placename deletion failed: ' . $exception->getMessage());
        http_response_code(404);
        renderPage('Dream not found', '<section class="card"><h1>Dream not found</h1><a href="/placenames">Back to your Dreams</a></section>');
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
    $content = '<section class="card"><p class="eyebrow">YOUR ACCOUNT</p><h1>Hello, ' . h($user['displayName']) . '.</h1>';
    $content .= '<p class="intro">Your Dreams account is ready. Manage the worlds you have shared.</p>';
    $content .= '<div class="account-actions"><a class="button" href="/placenames">Manage your Dreams</a><form method="post" action="/logout">' . csrfField($session->csrfToken()) . '<button class="secondary" type="submit">Log out</button></form></div></section>';
} else {
    $content = '<section class="hero"><p class="eyebrow">EXPLORE BEYOND THE ORDINARY</p><h1>Every world has a story.<br>Find yours.</h1>';
    $content .= '<p class="intro">Dreams is a directory for discovering and sharing serverless worlds in Overte.</p>';
    $content .= '<div class="actions"><a class="button" href="/register">Create account</a><a class="text-link" href="/login">Log in</a></div></section>';
}
renderPage('Home', $content);

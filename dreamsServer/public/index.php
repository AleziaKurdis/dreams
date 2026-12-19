<?php

declare(strict_types=1);

$services = require dirname(__DIR__) . '/app/bootstrap.php';
$session = $services['session'];
$users = $services['users'];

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
    echo '<main class="page"><header class="brand"><a href="/">Dreams</a><span>Find your next world.</span></header>';
    echo $content;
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
                $created = $users->create([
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

    $error = '';
    if (isset($_GET['registered'])) {
        $error = 'Your account was created. Please log in.';
    }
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

if ($path !== '/') {
    http_response_code(404);
    renderPage('Page not found', '<section class="card"><h1>Page not found</h1><p>That Dreams page does not exist.</p><a href="/">Return home</a></section>');
}

if ($user !== null) {
    $content = '<section class="card"><p class="eyebrow">YOUR ACCOUNT</p><h1>Hello, ' . h($user['displayName']) . '.</h1>';
    $content .= '<p class="intro">Your Dreams account is ready. The placename manager is coming next.</p>';
    $content .= '<form method="post" action="/logout">' . csrfField($session->csrfToken()) . '<button class="secondary" type="submit">Log out</button></form></section>';
} else {
    $content = '<section class="hero"><p class="eyebrow">EXPLORE BEYOND THE ORDINARY</p><h1>Every world has a story.<br>Find yours.</h1>';
    $content .= '<p class="intro">Dreams is a directory for discovering and sharing serverless worlds in Overte.</p>';
    $content .= '<div class="actions"><a class="button" href="/register">Create account</a><a class="text-link" href="/login">Log in</a></div></section>';
}
renderPage('Home', $content);

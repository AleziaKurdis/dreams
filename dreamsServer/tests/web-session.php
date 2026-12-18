<?php

declare(strict_types=1);

use Dreams\Repository\UserRepository;
use Dreams\Security\WebSession;
use Dreams\Storage\JsonFileStore;

require_once __DIR__ . '/../app/Storage/JsonFileStore.php';
require_once __DIR__ . '/../app/Repository/UserRepository.php';
require_once __DIR__ . '/../app/Security/WebSession.php';

function assertSession(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . '/dreams-session-' . bin2hex(random_bytes(6));
$data = $root . '/data';
$sessions = $root . '/sessions';
mkdir($data, 0700, true);
mkdir($sessions, 0700, true);
session_save_path($sessions);

try {
    $store = new JsonFileStore($data);
    $store->writeArray('users.json', [[
        'id' => 1,
        'displayName' => 'Session Tester',
        'profileImageURL' => '',
        'username' => 'sessiontester',
        'password' => password_hash('a-long-test-password', PASSWORD_DEFAULT),
        'email' => 'session@example.test',
    ]]);

    $users = new UserRepository($store);
    $session = new WebSession($users, $store);
    assertSession($session->login('sessiontester', 'a-long-test-password', '127.0.0.1'), 'Valid credentials should log in.');
    assertSession(($session->currentUser()['displayName'] ?? '') === 'Session Tester', 'Current user should be available.');
    $csrf = $session->csrfToken();
    assertSession($session->verifyCsrfToken($csrf), 'The issued CSRF token should validate.');
    assertSession(!$session->verifyCsrfToken('invalid-token'), 'An invalid CSRF token must fail.');

    $session->logout();
    assertSession($session->currentUser() === null, 'Logout should clear the authenticated user.');

    assertSession(!$session->login('sessiontester', 'wrong-password', '127.0.0.1'), 'Invalid credentials must fail.');

    echo "All Dreams web session tests passed.\n";
} finally {
    foreach (glob($root . '/{data,sessions}/*', GLOB_BRACE) ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    foreach ([$data, $sessions, $root] as $directory) {
        if (is_dir($directory)) {
            rmdir($directory);
        }
    }
}

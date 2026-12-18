<?php

declare(strict_types=1);

namespace Dreams\Security;

use Dreams\Repository\UserRepository;
use Dreams\Storage\JsonFileStore;
use RuntimeException;

/**
 * Browser-session authentication for the Dreams web manager.
 *
 * API credentials are deliberately not involved: this class manages only
 * first-party browser sessions.
 */
final class WebSession
{
    private const ATTEMPT_FILE = 'login_attempts.json';
    private const MAX_ATTEMPTS = 8;
    private const WINDOW_SECONDS = 900;

    public function __construct(
        private UserRepository $users,
        private JsonFileStore $store
    ) {
    }

    public function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        if (headers_sent()) {
            throw new RuntimeException('The session cannot be started after response output has begun.');
        }

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');

        session_name('DREAMSSESSID');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'secure' => $this->isHttpsRequest(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        if (!session_start()) {
            throw new RuntimeException('Unable to start the Dreams browser session.');
        }
    }

    /**
     * Authenticate a username/password pair.
     * Returns false for invalid credentials or a temporarily throttled login.
     */
    public function login(string $username, string $password, string $ipAddress): bool
    {
        $this->start();

        $username = strtolower(trim($username));
        $key = hash('sha256', strtolower(trim($ipAddress)) . "\0" . $username);
        $now = time();

        $blocked = false;
        $this->store->modifyArray(self::ATTEMPT_FILE, function (array $state) use ($key, $now, &$blocked): array {
            $attempts = array_values(array_filter(
                is_array($state[$key] ?? null) ? $state[$key] : [],
                static fn ($stamp): bool => is_int($stamp) && $stamp > $now - self::WINDOW_SECONDS
            ));
            $blocked = count($attempts) >= self::MAX_ATTEMPTS;
            $state[$key] = $attempts;
            return $state;
        });

        if ($blocked) {
            return false;
        }

        $user = $this->users->findByUsername($username);
        if ($user === null || !password_verify($password, (string)($user['password'] ?? ''))) {
            $this->store->modifyArray(self::ATTEMPT_FILE, function (array $state) use ($key, $now): array {
                $attempts = is_array($state[$key] ?? null) ? $state[$key] : [];
                $attempts = array_values(array_filter(
                    $attempts,
                    static fn ($stamp): bool => is_int($stamp) && $stamp > $now - self::WINDOW_SECONDS
                ));
                $attempts[] = $now;
                $state[$key] = $attempts;
                return $state;
            });
            return false;
        }

        $this->store->modifyArray(self::ATTEMPT_FILE, static function (array $state) use ($key): array {
            unset($state[$key]);
            return $state;
        });

        if (!session_regenerate_id(true)) {
            throw new RuntimeException('Unable to rotate the browser session identifier.');
        }

        $_SESSION = [
            'user_id' => (int)$user['id'],
            'csrf_token' => bin2hex(random_bytes(32)),
            'authenticated_at' => time(),
        ];

        return true;
    }

    public function currentUser(): ?array
    {
        $this->start();

        $userId = (int)($_SESSION['user_id'] ?? 0);
        if ($userId < 1) {
            return null;
        }

        $user = $this->users->findById($userId);
        if ($user === null) {
            $this->logout();
            return null;
        }

        return $this->users->publicProfile($user);
    }

    public function csrfToken(): string
    {
        $this->start();

        if (!isset($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    public function verifyCsrfToken(string $submittedToken): bool
    {
        $this->start();
        $expected = (string)($_SESSION['csrf_token'] ?? '');

        return $expected !== ''
            && $submittedToken !== ''
            && hash_equals($expected, $submittedToken);
    }

    public function logout(): void
    {
        $this->start();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $params['path'] ?: '/',
                'domain' => $params['domain'],
                'secure' => (bool)$params['secure'],
                'httponly' => (bool)$params['httponly'],
                'samesite' => $params['samesite'] ?: 'Lax',
            ]);
        }

        session_destroy();
    }

    private function isHttpsRequest(): bool
    {
        return isset($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off'
            && (string)$_SERVER['HTTPS'] !== '';
    }
}

<?php

declare(strict_types=1);

namespace Dreams\Repository;

use Dreams\Storage\JsonFileStore;
use InvalidArgumentException;
use RuntimeException;

/**
 * User account records backed by users.json.
 *
 * Password hashes are stored internally and are never included in returned
 * public profile data.
 */
final class UserRepository
{
    private const FILE = 'users.json';

    public function __construct(private JsonFileStore $store)
    {
    }

    public function create(array $input): array
    {
        $username = $this->normalizeUsername((string)($input['username'] ?? ''));
        $email = strtolower(trim((string)($input['email'] ?? '')));
        $password = (string)($input['password'] ?? '');
        $displayName = trim((string)($input['displayName'] ?? ''));

        $displayNameLength = preg_match_all('/./us', $displayName);
        if ($displayName === '' || $displayNameLength === false || $displayNameLength > 80) {
            throw new InvalidArgumentException('Display name is required and must be 80 characters or fewer.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new InvalidArgumentException('A valid email address is required.');
        }
        if (strlen($password) < 12) {
            throw new InvalidArgumentException('Password must contain at least 12 characters.');
        }

        $profileImageURL = trim((string)($input['profileImageURL'] ?? ''));
        if ($profileImageURL !== '' && !$this->isPublicHttpsUrl($profileImageURL)) {
            throw new InvalidArgumentException('Profile image URL must be a valid HTTPS URL.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);
        if ($hash === false) {
            throw new RuntimeException('Unable to hash the account password.');
        }

        $users = $this->store->modifyArray(self::FILE, function (array $users) use ($username, $email, $displayName, $profileImageURL, $hash): array {
            foreach ($users as $user) {
                if (strtolower((string)($user['username'] ?? '')) === $username) {
                    throw new InvalidArgumentException('That username is already in use.');
                }
                if (strtolower((string)($user['email'] ?? '')) === $email) {
                    throw new InvalidArgumentException('That email address is already in use.');
                }
            }

            $nextId = 1;
            foreach ($users as $user) {
                $nextId = max($nextId, ((int)($user['id'] ?? 0)) + 1);
            }

            $users[] = [
                'id' => $nextId,
                'displayName' => $displayName,
                'profileImageURL' => $profileImageURL,
                'username' => $username,
                'password' => $hash,
                'email' => $email,
            ];
            return $users;
        });

        return $this->publicProfile($users[array_key_last($users)]);
    }

    public function updateProfile(int $id, array $input): array
    {
        $displayName = trim((string)($input['displayName'] ?? ''));
        $displayNameLength = preg_match_all('/./us', $displayName);
        if ($displayName === '' || $displayNameLength === false || $displayNameLength > 72) {
            throw new InvalidArgumentException('Display name is required and must be 72 characters or fewer.');
        }

        $email = strtolower(trim((string)($input['email'] ?? '')));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 254) {
            throw new InvalidArgumentException('A valid email address is required.');
        }

        $profileImageURL = trim((string)($input['profileImageURL'] ?? ''));
        if ($profileImageURL !== '' && !$this->isPublicHttpsUrl($profileImageURL)) {
            throw new InvalidArgumentException('Profile image URL must be a valid HTTPS URL.');
        }

        $updated = null;
        $this->store->modifyArray(self::FILE, function (array $records) use ($id, $displayName, $email, $profileImageURL, &$updated): array {
            foreach ($records as $record) {
                if ((int)($record['id'] ?? 0) !== $id && strtolower((string)($record['email'] ?? '')) === $email) {
                    throw new InvalidArgumentException('That email address is already in use.');
                }
            }

            foreach ($records as &$record) {
                if ((int)($record['id'] ?? 0) === $id) {
                    $record['displayName'] = $displayName;
                    $record['profileImageURL'] = $profileImageURL;
                    $record['email'] = $email;
                    $updated = $record;
                    break;
                }
            }
            unset($record);

            if ($updated === null) {
                throw new InvalidArgumentException('The account could not be found.');
            }
            return $records;
        });

        return $updated;
    }

    /**
     * Return public profile fields for every account, keyed by user ID.
     * Private account data such as email addresses and password hashes are
     * deliberately excluded.
     */
    public function publicProfilesById(): array
    {
        $profiles = [];
        foreach ($this->store->readArray(self::FILE) as $user) {
            $profile = $this->publicProfile($user);
            $profiles[$profile['id']] = $profile;
        }
        return $profiles;
    }

    public function deleteById(int $id): void
    {
        $this->store->modifyArray(self::FILE, static function (array $records) use ($id): array {
            foreach ($records as $index => $record) {
                if ((int)($record['id'] ?? 0) === $id) {
                    array_splice($records, $index, 1);
                    return $records;
                }
            }
            throw new RuntimeException('The account could not be found.');
        });
    }

    public function findById(int $id): ?array
    {
        foreach ($this->store->readArray(self::FILE) as $user) {
            if ((int)($user['id'] ?? 0) === $id) {
                return $user;
            }
        }
        return null;
    }

    public function findByUsername(string $username): ?array
    {
        $username = $this->normalizeUsername($username);
        foreach ($this->store->readArray(self::FILE) as $user) {
            if (strtolower((string)($user['username'] ?? '')) === $username) {
                return $user;
            }
        }
        return null;
    }

    public function publicProfile(array $user): array
    {
        return [
            'id' => (int)$user['id'],
            'displayName' => (string)$user['displayName'],
            'profileImageURL' => (string)($user['profileImageURL'] ?? ''),
        ];
    }

    private function normalizeUsername(string $username): string
    {
        $username = strtolower(trim($username));
        if (!preg_match('/\A[a-z0-9][a-z0-9_.-]{2,31}\z/', $username)) {
            throw new InvalidArgumentException('Username must be 3–32 characters using letters, numbers, dots, underscores, or hyphens.');
        }
        return $username;
    }

    private function isPublicHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && !empty($parts['host'])
            && empty($parts['user'])
            && empty($parts['pass']);
    }
}

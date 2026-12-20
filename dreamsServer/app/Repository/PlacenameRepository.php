<?php

declare(strict_types=1);

namespace Dreams\Repository;

use Dreams\Storage\JsonFileStore;
use InvalidArgumentException;
use RuntimeException;

/**
 * Placename records with server-side ownership checks on every mutation.
 */
final class PlacenameRepository
{
    private const FILE = 'placenames.json';

    public function __construct(private JsonFileStore $store)
    {
    }

    public function create(int $authorId, array $input): array
    {
        if ($authorId < 1) {
            throw new InvalidArgumentException('A valid author is required.');
        }

        $record = $this->validatedFields($input);
        $records = $this->store->modifyArray(self::FILE, function (array $records) use ($record, $authorId): array {
            foreach ($records as $existing) {
                if (strcasecmp((string)($existing['name'] ?? ''), $record['name']) === 0) {
                    throw new InvalidArgumentException('That placename is already in use.');
                }
            }

            $nextId = 1;
            foreach ($records as $existing) {
                $nextId = max($nextId, ((int)($existing['id'] ?? 0)) + 1);
            }

            $record['id'] = $nextId;
            $record['authorID'] = $authorId;
            $records[] = $record;
            return $records;
        });

        return $records[array_key_last($records)];
    }

    public function findById(int $id): ?array
    {
        foreach ($this->store->readArray(self::FILE) as $record) {
            if ((int)($record['id'] ?? 0) === $id) {
                return $record;
            }
        }
        return null;
    }

    public function findByName(string $name): ?array
    {
        foreach ($this->store->readArray(self::FILE) as $record) {
            if (strcasecmp((string)($record['name'] ?? ''), trim($name)) === 0) {
                return $record;
            }
        }
        return null;
    }

    public function isNameAvailable(string $name): bool
    {
        $name = trim($name);
        $reservedNames = ['api', 'register', 'login', 'logout', 'placenames', 'account', 'assets', 'public', 'application'];
        return $name !== ''
            && !in_array(strtolower($name), $reservedNames, true)
            && $this->findByName($name) === null;
    }

    public function listAll(): array
    {
        return $this->store->readArray(self::FILE);
    }

    public function listByAuthor(int $authorId): array
    {
        return array_values(array_filter(
            $this->store->readArray(self::FILE),
            static fn (array $record): bool => (int)($record['authorID'] ?? 0) === $authorId
        ));
    }

    public function update(int $id, int $authorId, array $input): array
    {
        $existing = $this->findById($id);
        if ($existing === null) {
            throw new RuntimeException('Placename not found.');
        }
        if ((int)($existing['authorID'] ?? 0) !== $authorId) {
            throw new RuntimeException('You do not own this placename.');
        }
        $fields = $this->validatedFields($input, (string)($existing['name'] ?? ''), false);
        $updated = null;

        $this->store->modifyArray(self::FILE, function (array $records) use ($id, $authorId, $fields, &$updated): array {
            $found = false;
            foreach ($records as $index => $record) {
                if ((int)($record['id'] ?? 0) !== $id) {
                    continue;
                }
                $found = true;
                if ((int)($record['authorID'] ?? 0) !== $authorId) {
                    throw new RuntimeException('You do not own this placename.');
                }
                foreach ($records as $other) {
                    if ((int)($other['id'] ?? 0) !== $id && strcasecmp((string)($other['name'] ?? ''), $fields['name']) === 0) {
                        throw new InvalidArgumentException('That placename is already in use.');
                    }
                }
                $records[$index] = array_merge($record, $fields);
                $updated = $records[$index];
                break;
            }
            if (!$found) {
                throw new RuntimeException('Placename not found.');
            }
            return $records;
        });

        return $updated;
    }

    public function deleteByAuthor(int $authorId): void
    {
        $this->store->modifyArray(self::FILE, static function (array $records) use ($authorId): array {
            return array_values(array_filter($records, static fn (array $record): bool => (int)($record['authorID'] ?? 0) !== $authorId));
        });
    }

    public function delete(int $id, int $authorId): void
    {
        $this->store->modifyArray(self::FILE, function (array $records) use ($id, $authorId): array {
            foreach ($records as $index => $record) {
                if ((int)($record['id'] ?? 0) !== $id) {
                    continue;
                }
                if ((int)($record['authorID'] ?? 0) !== $authorId) {
                    throw new RuntimeException('You do not own this placename.');
                }
                array_splice($records, $index, 1);
                return $records;
            }
            throw new RuntimeException('Placename not found.');
        });
    }

    /**
     * Validate and canonicalize the landing path documented in navigation.md.
     * Position coordinates are bounded; the quaternion is normalized.
     */
    private function validatedFields(array $input, ?string $fixedName = null, bool $validateName = true): array
    {
        $name = $fixedName ?? trim((string)($input['name'] ?? ''));
        $description = trim((string)($input['description'] ?? ''));
        $image = trim((string)($input['image'] ?? ''));
        $source = trim((string)($input['serverlessJsonURL'] ?? ''));
        $path = trim((string)($input['path'] ?? ''));
        $publicVisible = array_key_exists('publicVisible', $input)
            ? filter_var($input['publicVisible'], FILTER_VALIDATE_BOOLEAN)
            : true;

        $descriptionLength = preg_match_all('/./us', $description);
        if ($validateName) {
            $nameLength = preg_match_all('/./us', $name);
            if ($name === '' || $nameLength === false || $nameLength > 80) {
                throw new InvalidArgumentException('Placename is required and must be 80 characters or fewer.');
            }
            if (preg_match('/\\A[A-Za-z0-9._~-]+\\z/D', $name) !== 1) {
                throw new InvalidArgumentException('Placename may contain only letters, numbers, hyphens, underscores, tildes, and periods.');
            }
            $reservedNames = ['api', 'register', 'login', 'logout', 'placenames', 'account', 'assets', 'public', 'application'];
            if (in_array(strtolower($name), $reservedNames, true)) {
                throw new InvalidArgumentException('That placename is reserved by Dreams.');
            }
        }
        if ($descriptionLength === false || $descriptionLength > 2000) {
            throw new InvalidArgumentException('Description must be 2000 characters or fewer.');
        }
        if (!$this->isHttpsUrl($source)) {
            throw new InvalidArgumentException('The serverless world JSON URL must use HTTPS.');
        }
        if ($image !== '' && !$this->isHttpsUrl($image)) {
            throw new InvalidArgumentException('Image URL must use HTTPS.');
        }

        return [
            'name' => $name,
            'image' => $image,
            'description' => $description,
            'serverlessJsonURL' => $source,
            'path' => $this->normalizePath($path),
            'publicVisible' => $publicVisible,
        ];
    }

    public function normalizeNavigationPath(string $path): string
    {
        $normalized = $this->normalizePath($path);
        if ($normalized === null) {
            throw new InvalidArgumentException('A navigation path is required.');
        }
        return $normalized;
    }

    private function normalizePath(string $path): ?string
    {
        if ($path === '') {
            return null;
        }
        if (!preg_match('/\A\/([^\/]+)\/([^\/]+)\z/D', $path, $matches)) {
            throw new InvalidArgumentException('Path must use /x,y,z/x,y,z,w format.');
        }

        $position = explode(',', $matches[1]);
        $orientation = explode(',', $matches[2]);
        if (count($position) !== 3 || count($orientation) !== 4) {
            throw new InvalidArgumentException('Path must contain three position and four orientation values.');
        }

        $coordinates = [];
        foreach ($position as $value) {
            $number = $this->parseFiniteNumber($value);
            if ($number < -16000 || $number > 16000) {
                throw new InvalidArgumentException('Position coordinates must be between -16000 and 16000.');
            }
            $coordinates[] = $number;
        }

        $quaternion = [];
        $magnitudeSquared = 0.0;
        foreach ($orientation as $value) {
            $number = $this->parseFiniteNumber($value);
            $quaternion[] = $number;
            $magnitudeSquared += $number * $number;
        }
        if (!is_finite($magnitudeSquared) || $magnitudeSquared < 1.0e-24) {
            throw new InvalidArgumentException('Orientation must be a non-zero quaternion.');
        }

        $magnitude = sqrt($magnitudeSquared);
        $normalized = array_map(static fn (float $value): float => $value / $magnitude, $quaternion);

        return '/' . implode(',', array_map($this->formatNumber(...), $coordinates))
            . '/' . implode(',', array_map($this->formatNumber(...), $normalized));
    }

    private function parseFiniteNumber(string $value): float
    {
        if (!preg_match('/\A[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:[eE][+-]?\d+)?\z/D', $value)) {
            throw new InvalidArgumentException('Path coordinates must be finite numeric values.');
        }
        $number = (float)$value;
        if (!is_finite($number)) {
            throw new InvalidArgumentException('Path coordinates must be finite numeric values.');
        }
        return $number;
    }

    private function formatNumber(float $number): string
    {
        if (abs($number) < 1.0e-12) {
            $number = 0.0;
        }
        return sprintf('%.10g', $number);
    }

    private function isHttpsUrl(string $url): bool
    {
        $parts = parse_url($url);
        return is_array($parts)
            && strtolower((string)($parts['scheme'] ?? '')) === 'https'
            && !empty($parts['host'])
            && empty($parts['user'])
            && empty($parts['pass']);
    }
}

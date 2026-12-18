<?php

declare(strict_types=1);

namespace Dreams\Storage;

use JsonException;
use RuntimeException;
use Throwable;

/**
 * Small, dependency-free JSON file store for private application data.
 *
 * Each data file is protected by a sibling lock file. Writes are performed
 * through a temporary file in the same directory followed by an atomic rename.
 */
final class JsonFileStore
{
    private string $directory;

    public function __construct(string $directory)
    {
        $resolvedDirectory = realpath($directory);

        if ($resolvedDirectory === false || !is_dir($resolvedDirectory)) {
            throw new RuntimeException('The JSON storage directory does not exist.');
        }

        if (!is_readable($resolvedDirectory) || !is_writable($resolvedDirectory)) {
            throw new RuntimeException('The JSON storage directory is not readable and writable by PHP.');
        }

        $this->directory = $resolvedDirectory;
    }

    /**
     * Read a JSON document. A missing file returns the supplied default;
     * malformed or unreadable files raise an exception.
     */
    public function read(string $filename, mixed $default = null): mixed
    {
        $path = $this->dataPath($filename);

        return $this->withLock($filename, LOCK_SH, function () use ($path, $default) {
            if (!file_exists($path)) {
                return $default;
            }

            if (!is_file($path) || !is_readable($path)) {
                throw new RuntimeException('The JSON data file is not a readable regular file.');
            }

            $contents = file_get_contents($path);

            if ($contents === false) {
                throw new RuntimeException('Unable to read the JSON data file.');
            }

            try {
                return json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException $exception) {
                throw new RuntimeException('The JSON data file contains invalid JSON.', 0, $exception);
            }
        });
    }

    /**
     * Read a JSON document that is expected to contain an array.
     */
    public function readArray(string $filename): array
    {
        $value = $this->read($filename, []);

        if (!is_array($value)) {
            throw new RuntimeException('The JSON data file must contain a JSON array or object.');
        }

        return $value;
    }

    /**
     * Replace a JSON document with the supplied value.
     */
    public function write(string $filename, mixed $value): void
    {
        $this->withLock($filename, LOCK_EX, function () use ($filename, $value): void {
            $this->writeUnlocked($filename, $value);
        });
    }

    /**
     * Replace a JSON document that is expected to contain an array.
     */
    public function writeArray(string $filename, array $value): void
    {
        $this->write($filename, $value);
    }

    /**
     * Perform an exclusive read-modify-write operation on an array document.
     *
     * The callback receives the current array and must return the replacement
     * array. The returned value is the array that was stored.
     */
    public function modifyArray(string $filename, callable $modifier): array
    {
        return $this->withLock($filename, LOCK_EX, function () use ($filename, $modifier): array {
            $path = $this->dataPath($filename);

            if (!file_exists($path)) {
                $current = [];
            } else {
                if (!is_file($path) || !is_readable($path)) {
                    throw new RuntimeException('The JSON data file is not a readable regular file.');
                }

                $contents = file_get_contents($path);

                if ($contents === false) {
                    throw new RuntimeException('Unable to read the JSON data file.');
                }

                try {
                    $current = json_decode($contents, true, 512, JSON_THROW_ON_ERROR);
                } catch (JsonException $exception) {
                    throw new RuntimeException('The JSON data file contains invalid JSON.', 0, $exception);
                }

                if (!is_array($current)) {
                    throw new RuntimeException('The JSON data file must contain a JSON array or object.');
                }
            }

            $updated = $modifier($current);

            if (!is_array($updated)) {
                throw new RuntimeException('The JSON storage modifier must return an array.');
            }

            $this->writeUnlocked($filename, $updated);

            return $updated;
        });
    }

    private function writeUnlocked(string $filename, mixed $value): void
    {
        $path = $this->dataPath($filename);

        try {
            $json = json_encode(
                $value,
                JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
            );
        } catch (JsonException $exception) {
            throw new RuntimeException('Unable to encode the JSON data.', 0, $exception);
        }

        $temporaryPath = $path . '.tmp.' . bin2hex(random_bytes(8));
        $handle = @fopen($temporaryPath, 'xb');

        if ($handle === false) {
            throw new RuntimeException('Unable to create a temporary JSON data file.');
        }

        $writeSucceeded = false;

        try {
            $length = strlen($json);
            $written = 0;

            while ($written < $length) {
                $result = fwrite($handle, substr($json, $written));

                if ($result === false || $result === 0) {
                    throw new RuntimeException('Unable to write the complete JSON data file.');
                }

                $written += $result;
            }

            if (!fflush($handle)) {
                throw new RuntimeException('Unable to flush the JSON data file.');
            }

            $writeSucceeded = true;
        } finally {
            fclose($handle);
        }

        if (!$writeSucceeded) {
            @unlink($temporaryPath);
            throw new RuntimeException('Unable to write the JSON data file.');
        }

        @chmod($temporaryPath, 0600);

        if (!@rename($temporaryPath, $path)) {
            @unlink($temporaryPath);
            throw new RuntimeException('Unable to replace the JSON data file.');
        }

        @chmod($path, 0600);
    }

    private function withLock(string $filename, int $lockMode, callable $callback): mixed
    {
        $lockPath = $this->dataPath($filename) . '.lock';
        $lockHandle = @fopen($lockPath, 'c');

        if ($lockHandle === false) {
            throw new RuntimeException('Unable to open the JSON storage lock file.');
        }

        try {
            @chmod($lockPath, 0600);

            if (!flock($lockHandle, $lockMode)) {
                throw new RuntimeException('Unable to acquire the JSON storage lock.');
            }

            try {
                return $callback();
            } finally {
                flock($lockHandle, LOCK_UN);
            }
        } finally {
            fclose($lockHandle);
        }
    }

    private function dataPath(string $filename): string
    {
        if (!preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_-]*\.json\z/D', $filename)) {
            throw new RuntimeException('Invalid JSON storage filename.');
        }

        return $this->directory . DIRECTORY_SEPARATOR . $filename;
    }
}

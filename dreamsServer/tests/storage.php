<?php

declare(strict_types=1);

require_once __DIR__ . '/../app/Storage/JsonFileStore.php';

use Dreams\Storage\JsonFileStore;

function assertSameValue(mixed $expected, mixed $actual, string $message): void
{
    if ($expected !== $actual) {
        throw new RuntimeException($message);
    }
}

function assertThrows(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (RuntimeException) {
        return;
    }

    throw new RuntimeException($message);
}

$directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'dreams-storage-test-' . bin2hex(random_bytes(6));

if (!mkdir($directory, 0700)) {
    throw new RuntimeException('Unable to create the temporary test directory.');
}

try {
    $store = new JsonFileStore($directory);

    assertSameValue([], $store->readArray('placenames.json'), 'A missing array file should read as an empty array.');

    $store->writeArray('placenames.json', [
        ['id' => 1, 'name' => 'Crystal Garden'],
    ]);

    assertSameValue(
        [['id' => 1, 'name' => 'Crystal Garden']],
        $store->readArray('placenames.json'),
        'Written JSON data should be readable.'
    );

    $updated = $store->modifyArray('placenames.json', function (array $records): array {
        $records[] = ['id' => 2, 'name' => 'Blue Lagoon'];
        return $records;
    });

    assertSameValue(2, count($updated), 'The modifier should return the updated array.');
    assertSameValue(2, count($store->readArray('placenames.json')), 'The modified data should be persisted.');

    file_put_contents($directory . '/broken.json', '{invalid');

    assertThrows(
        fn () => $store->readArray('broken.json'),
        'Malformed JSON must raise an exception.'
    );

    assertThrows(
        fn () => $store->readArray('../outside.json'),
        'Path traversal filenames must be rejected.'
    );

    echo "All Dreams JSON storage tests passed." . PHP_EOL;
} finally {
    foreach (glob($directory . DIRECTORY_SEPARATOR . '*') ?: [] as $path) {
        if (is_file($path)) {
            unlink($path);
        }
    }

    rmdir($directory);
}

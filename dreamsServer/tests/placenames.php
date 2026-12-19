<?php

declare(strict_types=1);

use Dreams\Repository\PlacenameRepository;
use Dreams\Storage\JsonFileStore;

require_once __DIR__ . '/../app/Storage/JsonFileStore.php';
require_once __DIR__ . '/../app/Repository/PlacenameRepository.php';

function assertPlacename(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

function expectPlacenameException(callable $callback, string $message): void
{
    try {
        $callback();
    } catch (InvalidArgumentException|RuntimeException) {
        return;
    }
    throw new RuntimeException($message);
}

$root = sys_get_temp_dir() . '/dreams-placenames-' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);

try {
    $repository = new PlacenameRepository(new JsonFileStore($root));
    $input = [
        'name' => 'Crystal Garden',
        'image' => 'https://example.test/crystal.jpg',
        'description' => 'A quiet place.',
        'serverlessJsonURL' => 'https://example.test/world.json',
        'path' => '/230,345,344/0,1,0,0',
        'publicVisible' => '1',
    ];

    $created = $repository->create(7, $input);
    assertPlacename($created['id'] === 1, 'First placename should receive ID 1.');
    assertPlacename($created['authorID'] === 7, 'Owner ID must come from the server-side argument.');
    assertPlacename($created['path'] === '/230,345,344/0,1,0,0', 'A unit quaternion should remain unchanged.');
    assertPlacename($created['publicVisible'] === true, 'Public visibility should be stored as enabled.');
    assertPlacename($repository->isNameAvailable('Another Place'), 'Unused names should be available.');
    assertPlacename(!$repository->isNameAvailable('crystal garden'), 'Existing names should be unavailable case-insensitively.');
    $private = $repository->create(7, array_merge($input, ['name' => 'Private Place', 'publicVisible' => '0', 'image' => '', 'path' => '']));
    assertPlacename($private['publicVisible'] === false, 'Public visibility can be disabled.');
    assertPlacename($private['path'] === null, 'An empty landing path should be stored as null.');
    expectPlacenameException(fn () => $repository->create(7, array_merge($input, ['name' => 'No Thumbnail', 'image' => ''])), 'Public places must have a thumbnail.');
    expectPlacenameException(fn () => $repository->create(7, array_merge($input, ['name' => 'Too Long', 'description' => str_repeat('x', 1025)])), 'Descriptions longer than 1024 characters must be rejected.');

    $normalized = $repository->create(7, array_merge($input, [
        'name' => 'Quaternion Test',
        'path' => '/1,2,3/0,2,0,0',
    ]));
    assertPlacename($normalized['path'] === '/1,2,3/0,1,0,0', 'Quaternion should be normalized.');

    assertPlacename(count($repository->listByAuthor(7)) === 2, 'Owner listing should return both records.');
    assertPlacename(count($repository->listByAuthor(8)) === 0, 'Other users should not see these records in their manager listing.');

    expectPlacenameException(
        fn () => $repository->create(7, array_merge($input, ['name' => 'crystal garden'])),
        'Duplicate names should be rejected case-insensitively.'
    );
    expectPlacenameException(
        fn () => $repository->create(7, array_merge($input, ['name' => 'Out of Bounds', 'path' => '/16001,0,0/0,0,0,1'])),
        'Out-of-range positions should be rejected.'
    );
    expectPlacenameException(
        fn () => $repository->create(7, array_merge($input, ['name' => 'Bad Quaternion', 'path' => '/0,0,0/0,0,0,0'])),
        'A zero quaternion should be rejected.'
    );

    $updated = $repository->update(1, 7, array_merge($input, ['name' => 'Tampered Name']));
    assertPlacename($updated['name'] === 'Crystal Garden', 'Place names must remain unchanged during edits.');
    expectPlacenameException(
        fn () => $repository->update(1, 8, array_merge($input, ['name' => 'Hijacked'])),
        'A different user must not update the record.'
    );
    expectPlacenameException(
        fn () => $repository->delete(1, 8),
        'A different user must not delete the record.'
    );

    $repository->delete(1, 7);
    assertPlacename($repository->findById(1) === null, 'Owner should be able to delete a record.');

    echo "All Dreams placename tests passed.\n";
} finally {
    foreach (glob($root . '/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($root);
}

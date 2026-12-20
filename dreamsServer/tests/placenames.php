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
    ];

    $created = $repository->create(7, $input);
    assertPlacename($created['id'] === 1, 'First placename should receive ID 1.');
    assertPlacename($created['authorID'] === 7, 'Owner ID must come from the server-side argument.');
    assertPlacename($created['path'] === '/230,345,344/0,1,0,0', 'A unit quaternion should remain unchanged.');
    assertPlacename($created['publicVisible'] === true, 'Public visibility should default to true for new places.');
    $privatePlace = $repository->create(7, array_merge($input, ['name' => 'Private Place', 'publicVisible' => '0']));
    assertPlacename($privatePlace['publicVisible'] === false, 'An explicitly unchecked public visibility option should be stored as false.');
    assertPlacename(!$repository->isNameAvailable(''), 'An empty name should not be reported as available.');
    assertPlacename($repository->isNameAvailable('A Different Place'), 'A name not in use should be available.');
    assertPlacename(!$repository->isNameAvailable('crystal garden'), 'An existing name should be unavailable case-insensitively.');
    foreach (['app', 'config', 'tests', 'docs'] as $reservedName) {
        assertPlacename(!$repository->isNameAvailable($reservedName) && !$repository->isNameAvailable(strtoupper($reservedName)), 'Reserved directory name should be unavailable case-insensitively: ' . $reservedName);
    }
    assertPlacename(!$repository->isNameAvailable('PUBLIC') && !$repository->isNameAvailable('Application'), 'Existing reserved names should remain unavailable in the live name check.');
    $nullPath = $repository->create(7, array_merge($input, ['name' => 'NullPath', 'path' => '']));
    assertPlacename($nullPath['path'] === null, 'An empty landing path should be stored as null.');
    foreach (['Place Name', 'bad/name', 'name?query', 'name#fragment', 'étoile', 'api', 'PUBLIC', 'Application', 'login', 'app', 'CONFIG', 'Tests', 'Docs'] as $invalidName) {
        expectPlacename(
            fn () => $repository->create(7, array_merge($input, ['name' => $invalidName])),
            'Names containing invalid characters or reserved application names must be rejected.'
        );
    }
    $urlSafeName = $repository->create(7, array_merge($input, ['name' => 'A-z_09.~']));
    assertPlacename($urlSafeName['name'] === 'A-z_09.~', 'All explicitly allowed URL-safe characters should be accepted.');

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

    $updated = $repository->update(1, 7, ['description' => 'Updated description', 'image' => 'https://example.test/updated.jpg', 'serverlessJsonURL' => 'https://example.test/updated-world.json', 'path' => '']);
    assertPlacename($updated['name'] === 'Crystal Garden', 'Editing without a submitted name must preserve its existing name.');
    assertPlacename($updated['description'] === 'Updated description', 'Owner should be able to update editable fields.');
    $privateUpdate = $repository->update(1, 7, ['description' => 'Private now', 'image' => '', 'serverlessJsonURL' => 'https://example.test/world.json', 'path' => '', 'publicVisible' => '0']);
    assertPlacename($privateUpdate['publicVisible'] === false, 'Editing should persist public visibility as false.');
    $publicUpdate = $repository->update(1, 7, ['description' => 'Public again', 'image' => 'https://example.test/crystal.jpg', 'serverlessJsonURL' => 'https://example.test/world.json', 'path' => '', 'publicVisible' => '1']);
    assertPlacename($publicUpdate['publicVisible'] === true, 'Editing should persist public visibility as true.');
    $tamperedUpdate = $repository->update(1, 7, array_merge($input, ['name' => 'NotAllowed']));
    assertPlacename($tamperedUpdate['name'] === 'Crystal Garden', 'A submitted replacement name must be ignored during editing.');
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

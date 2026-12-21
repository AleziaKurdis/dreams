<?php

declare(strict_types=1);

use Dreams\Repository\PlacenameRepository;
use Dreams\Storage\JsonFileStore;

require_once __DIR__ . '/../app/Storage/JsonFileStore.php';
require_once __DIR__ . '/../app/Repository/PlacenameRepository.php';

function assertOptionalThumbnail(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$root = sys_get_temp_dir() . '/dreams-optional-thumbnail-' . bin2hex(random_bytes(6));
mkdir($root, 0700, true);

try {
    $repository = new PlacenameRepository(new JsonFileStore($root));
    $created = $repository->create(7, [
        'name' => 'Public-Without-Thumbnail',
        'image' => '',
        'description' => 'A public place without a thumbnail.',
        'serverlessJsonURL' => 'https://example.test/world.json',
        'path' => '',
        'publicVisible' => '1',
    ]);

    assertOptionalThumbnail($created['publicVisible'] === true, 'The place should remain publicly visible.');
    assertOptionalThumbnail($created['image'] === '', 'A public place should be allowed to have no thumbnail.');

    $updated = $repository->update(1, 7, [
        'image' => '',
        'description' => 'Still public, still without a thumbnail.',
        'serverlessJsonURL' => 'https://example.test/world.json',
        'path' => '',
        'publicVisible' => '1',
    ]);

    assertOptionalThumbnail($updated['publicVisible'] === true, 'Editing should preserve public visibility.');
    assertOptionalThumbnail($updated['image'] === '', 'A public place should remain valid when its thumbnail is cleared.');

    echo "All optional thumbnail tests passed.\n";
} finally {
    foreach (glob($root . '/*') ?: [] as $file) {
        if (is_file($file)) {
            unlink($file);
        }
    }
    rmdir($root);
}

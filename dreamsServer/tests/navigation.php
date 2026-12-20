<?php

declare(strict_types=1);

use Dreams\Navigation\NavigationProvider;

require_once __DIR__ . '/../app/Navigation/NavigationProvider.php';

function assertNavigation(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

$canonicalize = static function (string $path): string {
    if (!preg_match('/\A\/([^\/]+)\/([^\/]+)\z/D', $path, $matches)) {
        throw new InvalidArgumentException('Malformed path.');
    }
    $position = explode(',', $matches[1]);
    $rotation = explode(',', $matches[2]);
    if (count($position) !== 3 || count($rotation) !== 4) {
        throw new InvalidArgumentException('Wrong component count.');
    }
    foreach ($position as $number) {
        if (!is_numeric($number) || !is_finite((float)$number) || (float)$number < -16000 || (float)$number > 16000) {
            throw new InvalidArgumentException('Invalid position.');
        }
    }
    $values = array_map('floatval', $rotation);
    $length = sqrt(array_sum(array_map(static fn (float $v): float => $v * $v, $values)));
    if (!is_finite($length) || $length < 1.0e-12) {
        throw new InvalidArgumentException('Invalid quaternion.');
    }
    $values = array_map(static fn (float $v): float => $v / $length, $values);
    return '/' . implode(',', $position) . '/' . implode(',', array_map(static fn (float $v): string => sprintf('%.10g', $v), $values));
};

$base = NavigationProvider::parseRequestPath('/MINOS', $canonicalize);
assertNavigation($base === ['name' => 'MINOS', 'destination' => null], 'A base Dream URL should not force a destination.');

$position = NavigationProvider::parseRequestPath('/MINOS/-1,2.5,3e1', $canonicalize);
assertNavigation($position['destination'] === '/-1,2.5,3e1/0,0,0,1', 'A position URL should use the identity quaternion.');

$full = NavigationProvider::parseRequestPath('/MINOS/1,2,3/0,2,0,0', $canonicalize);
assertNavigation($full['destination'] === '/1,2,3/0,1,0,0', 'An explicit quaternion should be normalized.');

$decoded = NavigationProvider::parseRequestPath('/A%2Ez', $canonicalize);
assertNavigation($decoded['name'] === 'A.z', 'The placename segment should be URL-decoded once.');

foreach (['/app', '/config', '/tests', '/docs', '/APP', '/CONFIG', '/TESTS', '/DOCS'] as $reservedPath) {
    try {
        NavigationProvider::parseRequestPath($reservedPath, $canonicalize);
    } catch (InvalidArgumentException|RuntimeException) {
        continue;
    }
    throw new RuntimeException('Reserved directory name was accepted as a Dream URL: ' . $reservedPath);
}

foreach (['/MINOS/1,2', '/MINOS/1,2,3/0,0,0', '/MINOS/16001,0,0', '/MINOS/0,0,0/0,0,0,0', '/MINOS/1,2,3/0,0,0,1/extra', '/bad%2Fname'] as $invalid) {
    try {
        NavigationProvider::parseRequestPath($invalid, $canonicalize);
    } catch (InvalidArgumentException|RuntimeException) {
        continue;
    }
    throw new RuntimeException('Invalid Dream address was accepted: ' . $invalid);
}

echo "All Dreams navigation tests passed.\n";

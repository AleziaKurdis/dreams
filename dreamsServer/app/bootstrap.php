<?php

declare(strict_types=1);

use Dreams\Repository\UserRepository;
use Dreams\Security\WebSession;
use Dreams\Storage\JsonFileStore;

require_once __DIR__ . '/Storage/JsonFileStore.php';
require_once __DIR__ . '/Repository/UserRepository.php';
require_once __DIR__ . '/Security/WebSession.php';

$dataDirectory = dirname(__DIR__) . '/data';

$store = new JsonFileStore($dataDirectory);
$users = new UserRepository($store);
$session = new WebSession($users, $store);

return [
    'store' => $store,
    'users' => $users,
    'session' => $session,
];

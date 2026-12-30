<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Dotenv;

$basePath = dirname(__DIR__);
$env = Dotenv::load($basePath . '/.env');

$config = Config::fromFiles([
    'app' => $basePath . '/config/app.php',
    'auth' => $basePath . '/config/auth.php',
    'database' => $basePath . '/config/database.php',
    'oauth' => $basePath . '/config/oauth.php',
    'erp' => $basePath . '/config/erp.php',
], $env);

$buildContainer = require __DIR__ . '/container.php';
$container = $buildContainer($config, $basePath);

$buildApplication = require __DIR__ . '/application.php';

return $buildApplication($container, $basePath);

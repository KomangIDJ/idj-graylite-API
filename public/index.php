<?php

declare(strict_types=1);

use App\Core\RequestFactory;
use App\Core\ResponseEmitter;

$basePath = dirname(__DIR__);

error_reporting(E_ALL);
ini_set('display_errors', '0');

require $basePath . '/vendor/autoload.php';

/** @var App\Core\Application $application */
$application = require $basePath . '/bootstrap/app.php';

$request = RequestFactory::fromGlobals();
$response = $application->handle($request);

ResponseEmitter::emit($response);

<?php

declare(strict_types=1);

use App\Controllers\HomeController;
use App\Controllers\LoginController;
use App\Controllers\RevokeController;
use App\Controllers\TokenController;

return [
    ['GET', '/', HomeController::class, 'handle'],
    ['POST', '/login', LoginController::class, 'handle'],
    ['POST', '/oauth/token', TokenController::class, 'handle'],
    ['POST', '/oauth/revoke', RevokeController::class, 'handle'],
];

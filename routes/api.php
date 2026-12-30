<?php

declare(strict_types=1);

use App\Controllers\BonusController;
use App\Controllers\HealthController;
use App\Controllers\MeController;
use App\Controllers\UsersController;
use App\Controllers\SalesController;

return [
    ['GET', '/health', HealthController::class, 'handle'],
    ['GET', '/api/v1/me', MeController::class, 'handle'],
    ['GET', '/api/v1/users', UsersController::class, 'handle'],
    ['GET', '/api/v1/reports/sales', SalesController::class, 'index'],
    ['GET', '/api/v1/reports/bonus', BonusController::class, 'index'],
];

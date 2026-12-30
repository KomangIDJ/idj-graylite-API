<?php

declare(strict_types=1);

use App\Auth\FileStore;
use App\Core\Config;
use App\Core\Dotenv;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$env = Dotenv::load($basePath . '/.env');
$config = Config::fromFiles([
    'app' => $basePath . '/config/app.php',
    'auth' => $basePath . '/config/auth.php',
], $env);

$driver = strtolower(trim((string) $config->get('auth.storage.driver', 'database')));
$appEnv = strtolower(trim((string) $config->get('app.env', 'production')));

if ($driver !== 'file') {
    fwrite(STDERR, "Set AUTH_STORAGE=file in .env before running scripts/seed-file-auth.php.\n");
    exit(1);
}

if (!in_array($appEnv, ['local', 'testing'], true)) {
    fwrite(STDERR, "Refusing to seed file auth storage outside local/testing environments.\n");
    exit(1);
}

$force = in_array('--force', $argv ?? [], true);
$options = [];
foreach (array_slice($argv ?? [], 1) as $arg) {
    if (str_starts_with($arg, '--') && str_contains($arg, '=')) {
        [$key, $value] = explode('=', substr($arg, 2), 2);
        $options[$key] = trim($value);
    }
}

$clientId = $options['client-id'] ?? (string) $config->get('auth.seed.client_id', 'frontend');
$clientName = $options['name'] ?? (string) $config->get('auth.seed.client_name', 'Frontend App');
$redirectUri = $options['redirect-uri'] ?? (string) $config->get('auth.seed.redirect_uri', '');

if ($clientId === '') {
    fwrite(STDERR, "Client ID must not be empty.\n");
    exit(1);
}

if ($redirectUri === '') {
    fwrite(
        STDERR,
        "Set OAUTH_REDIRECT_URI in .env or pass --redirect-uri=https://app.example.com/callback.\n"
    );
    exit(1);
}

if (filter_var($redirectUri, FILTER_VALIDATE_URL) === false) {
    fwrite(STDERR, "Redirect URI must be a valid URL.\n");
    exit(1);
}

$storagePath = (string) $config->get('auth.storage.path', $basePath . '/storage/auth');
$store = new FileStore($storagePath);

$updated = $store->update(
    'clients',
    static function (array &$clients) use ($clientId, $clientName, $redirectUri, $force): bool {
        if (!$force && isset($clients[$clientId])) {
            return false;
        }

        $clients[$clientId] = [
            'client_id' => $clientId,
            'name' => $clientName,
            'secret_hash' => null,
            'is_confidential' => false,
            'is_active' => true,
            'redirect_uris' => [$redirectUri],
        ];

        return true;
    }
);

if (!$updated) {
    fwrite(
        STDERR,
        sprintf("Client '%s' already exists in %s/clients.json. Pass --force to overwrite.\n", $clientId, $storagePath)
    );
    exit(1);
}

fwrite(STDOUT, sprintf("Seeded public OAuth client '%s' in %s/clients.json\n", $clientId, $storagePath));
fwrite(STDOUT, sprintf("Redirect URI: %s\n", $redirectUri));
fwrite(STDOUT, "File permissions are 0600 and storage/auth/ is git-ignored.\n");

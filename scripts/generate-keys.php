<?php

declare(strict_types=1);

use App\Core\Config;
use App\Core\Dotenv;

$basePath = dirname(__DIR__);
require $basePath . '/vendor/autoload.php';

$env = Dotenv::load($basePath . '/.env');
$config = Config::fromFiles(['oauth' => $basePath . '/config/oauth.php'], $env);

$force = in_array('--force', $argv ?? [], true);
$privatePath = (string) $config->get('oauth.private_key_path', '');
$publicPath = (string) $config->get('oauth.public_key_path', '');

if ($privatePath === '' || $publicPath === '') {
    fwrite(STDERR, "OAuth key paths are not configured.\n");
    exit(1);
}

if (!$force && (file_exists($privatePath) || file_exists($publicPath))) {
    fwrite(STDERR, "OAuth keys already exist. Pass --force to overwrite them.\n");
    exit(1);
}

$resource = openssl_pkey_new([
    'private_key_bits' => 2048,
    'private_key_type' => OPENSSL_KEYTYPE_RSA,
]);

if ($resource === false) {
    fwrite(STDERR, "Unable to generate an RSA key pair.\n");
    exit(1);
}

$privatePem = '';
if (!openssl_pkey_export($resource, $privatePem)) {
    fwrite(STDERR, "Unable to export the private key.\n");
    exit(1);
}

$details = openssl_pkey_get_details($resource);
if (!is_array($details) || !isset($details['key']) || !is_string($details['key'])) {
    fwrite(STDERR, "Unable to export the public key.\n");
    exit(1);
}

foreach ([dirname($privatePath), dirname($publicPath)] as $directory) {
    if (!is_dir($directory) && !mkdir($directory, 0700, true) && !is_dir($directory)) {
        fwrite(STDERR, sprintf("Unable to create directory %s\n", $directory));
        exit(1);
    }
}

file_put_contents($privatePath, $privatePem);
chmod($privatePath, 0600);
file_put_contents($publicPath, $details['key']);
chmod($publicPath, 0600);

fwrite(STDOUT, sprintf("Private key written to %s\n", $privatePath));
fwrite(STDOUT, sprintf("Public key written to %s\n", $publicPath));
fwrite(STDOUT, "Both files use permissions 0600 and must stay out of git.\n");
fwrite(STDOUT, "Set OAUTH_ENCRYPTION_KEY in .env to a random value of at least 32 characters.\n");

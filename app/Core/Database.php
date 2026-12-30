<?php

declare(strict_types=1);

namespace App\Core;

use App\Exceptions\ConfigurationException;
use PDO;

class Database
{
    private ?PDO $pdo = null;

    public function __construct(private readonly Config $config)
    {
    }

    public function connection(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        if (!extension_loaded('pdo_sqlsrv')) {
            throw new ConfigurationException('The pdo_sqlsrv PHP extension is required.');
        }

        $dsn = (string) $this->config->get('database.dsn', '');
        $user = (string) $this->config->get('database.user', '');
        $password = (string) $this->config->get('database.password', '');

        if ($dsn === '' || $user === '') {
            throw new ConfigurationException('Database connection settings are not configured.');
        }

        $this->pdo = new PDO($dsn, $user, $password, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);

        return $this->pdo;
    }

    public function healthCheck(): bool
    {
        $statement = $this->connection()->query('SELECT 1');
        $value = $statement === false ? false : $statement->fetchColumn();

        return (int) $value === 1;
    }
}

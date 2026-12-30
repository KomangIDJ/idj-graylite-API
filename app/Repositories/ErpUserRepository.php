<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use App\Exceptions\ConfigurationException;
use InvalidArgumentException;
use PDO;

/**
 * Read-only access to the ERP users table. Table and column names come from configuration
 * because the ERP schema must be confirmed before use.
 */
final class ErpUserRepository implements ErpUserRepositoryInterface
{
    private const TABLE = '[System].[user.management]';

    /**
     * @var array{id: string, username: string, password: string, active: string}
     */
    private array $columns;

    /**
     * @param array<string, mixed> $columns
     */
    public function __construct(
        private readonly Database $database,
        array $columns
    ) {
        $this->columns = [
            'id' => self::requireColumn($columns['id'] ?? null, 'ERP_USERS_ID_COLUMN'),
            'username' => self::requireColumn($columns['username'] ?? null, 'ERP_USERS_USERNAME_COLUMN'),
            'password' => self::requireColumn($columns['password'] ?? null, 'ERP_USERS_PASSWORD_COLUMN'),
            'active' => self::requireColumn($columns['active'] ?? null, 'ERP_USERS_ACTIVE_COLUMN'),
        ];
    }

    public function findByUsername(string $username): ?array
    {
        $sql = sprintf(
            'SELECT %s AS [erp_id], %s AS [erp_username], %s AS [erp_password], %s AS [erp_active] '
            . 'FROM %s WHERE %s = ?',
            $this->quoted('id'),
            $this->quoted('username'),
            $this->quoted('password'),
            $this->quoted('active'),
            self::TABLE,
            $this->quoted('username')
        );

        $statement = $this->database->connection()->prepare($sql);
        $statement->execute([$username]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'id' => $row['erp_id'],
            'username' => (string) $row['erp_username'],
            'password' => (string) $row['erp_password'],
            'active' => self::toBool($row['erp_active']),
        ];
    }

    public function findById(string $id): ?array
    {
        $sql = sprintf(
            'SELECT %s AS [erp_id], %s AS [erp_username], %s AS [erp_active] FROM %s WHERE %s = ?',
            $this->quoted('id'),
            $this->quoted('username'),
            $this->quoted('active'),
            self::TABLE,
            $this->quoted('id')
        );

        $statement = $this->database->connection()->prepare($sql);
        $statement->execute([$id]);
        $row = $statement->fetch();

        if ($row === false) {
            return null;
        }

        return [
            'id' => $row['erp_id'],
            'username' => (string) $row['erp_username'],
            'active' => self::toBool($row['erp_active']),
        ];
    }

    public function list(int $offset, int $limit, string $sortColumn, string $direction): array
    {
        $sortMap = [
            'id' => $this->quoted('id'),
            'username' => $this->quoted('username'),
        ];

        if (!array_key_exists($sortColumn, $sortMap)) {
            throw new InvalidArgumentException('Unsupported sort column.');
        }

        $direction = strtoupper($direction);
        if (!in_array($direction, ['ASC', 'DESC'], true)) {
            throw new InvalidArgumentException('Unsupported sort direction.');
        }

        $orderBy = $sortColumn === 'id'
            ? sprintf('%s %s', $sortMap['id'], $direction)
            : sprintf('%s %s, %s ASC', $sortMap[$sortColumn], $direction, $sortMap['id']);

        $sql = sprintf(
            'SELECT %s AS [id], %s AS [username] FROM %s ORDER BY %s OFFSET ? ROWS FETCH NEXT ? ROWS ONLY',
            $sortMap['id'],
            $sortMap['username'],
            self::TABLE,
            $orderBy
        );

        $statement = $this->database->connection()->prepare($sql);
        $statement->bindValue(1, $offset, PDO::PARAM_INT);
        $statement->bindValue(2, $limit, PDO::PARAM_INT);
        $statement->execute();

        $rows = [];
        while (($row = $statement->fetch()) !== false) {
            $rows[] = [
                'id' => $row['id'],
                'username' => (string) $row['username'],
            ];
        }

        return $rows;
    }

    public function count(): int
    {
        $sql = sprintf('SELECT COUNT(*) AS [total] FROM %s', self::TABLE);
        $statement = $this->database->connection()->query($sql);
        $total = $statement === false ? false : $statement->fetchColumn();

        return is_numeric($total) ? (int) $total : 0;
    }

    private static function requireColumn(mixed $value, string $envName): string
    {
        if (!is_string($value)) {
            throw new ConfigurationException(
                sprintf('ERP users column mapping is not configured (%s).', $envName)
            );
        }

        $value = trim($value);
        if ($value === '' || strlen($value) > 128 || str_contains($value, "\0")) {
            throw new ConfigurationException(
                sprintf('ERP users column mapping is not configured (%s).', $envName)
            );
        }

        return $value;
    }

    private function quoted(string $key): string
    {
        return '[' . str_replace(']', ']]', $this->columns[$key]) . ']';
    }

    private static function toBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        $filtered = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);

        return $filtered === true;
    }
}

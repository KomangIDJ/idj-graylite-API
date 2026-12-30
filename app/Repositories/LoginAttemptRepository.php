<?php

declare(strict_types=1);

namespace App\Repositories;

use App\Core\Database;
use PDO;

final class LoginAttemptRepository implements LoginAttemptRepositoryInterface
{
    public function __construct(private readonly Database $database)
    {
    }

    public function countRecentFailures(string $username, string $ipAddress, int $windowMinutes): int
    {
        $sql = 'SELECT COUNT(*) AS [failures] FROM [Auth].[login_attempts] '
            . 'WHERE [username] = ? AND [ip_address] = ? AND [success] = 0 '
            . 'AND [attempted_at] >= DATEADD(MINUTE, ?, SYSUTCDATETIME())';

        $statement = $this->database->connection()->prepare($sql);
        $statement->bindValue(1, $username, PDO::PARAM_STR);
        $statement->bindValue(2, $ipAddress, PDO::PARAM_STR);
        $statement->bindValue(3, -$windowMinutes, PDO::PARAM_INT);
        $statement->execute();

        $count = $statement->fetchColumn();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function recordAttempt(string $username, string $ipAddress, bool $success): void
    {
        $sql = 'INSERT INTO [Auth].[login_attempts] '
            . '([username], [ip_address], [success], [attempted_at]) '
            . 'VALUES (?, ?, ?, SYSUTCDATETIME())';

        $statement = $this->database->connection()->prepare($sql);
        $statement->bindValue(1, $username, PDO::PARAM_STR);
        $statement->bindValue(2, $ipAddress, PDO::PARAM_STR);
        $statement->bindValue(3, $success ? 1 : 0, PDO::PARAM_INT);
        $statement->execute();
    }
}

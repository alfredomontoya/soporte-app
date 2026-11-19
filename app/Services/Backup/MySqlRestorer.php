<?php

namespace App\Services\Backup;

use App\Contracts\DatabaseRestorer;
use App\Exceptions\BackupException;
use Symfony\Component\Process\Process;

/**
 * Restores a SQL dump with the native mysql binary.
 *
 * The SQL is sent through stdin so large dumps never appear on the command line.
 */
class MySqlRestorer implements DatabaseRestorer
{
    public function restore(string $sql): void
    {
        $binary = trim((string) config('support.backup.mysql_path'));

        if ($binary === '') {
            throw new BackupException('Configure BACKUP_MYSQL_PATH con la ruta absoluta de mysql.');
        }

        $connection = $this->connection();

        $process = new Process(
            $this->command($binary, $connection),
            base_path(),
            $this->environment($connection),
        );

        $process->setTimeout((float) config('support.backup.timeout', 600));
        $process->setIdleTimeout((float) config('support.backup.timeout', 600));
        $process->setInput($sql);
        $process->run();

        if (! $process->isSuccessful()) {
            throw new BackupException($this->failureMessage($process));
        }
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return list<string>
     */
    private function command(string $binary, array $connection): array
    {
        $command = [
            $binary,
            '--host='.(string) $connection['host'],
            '--port='.(string) $connection['port'],
            '--default-character-set=utf8mb4',
        ];

        if (filled($connection['username'] ?? null)) {
            $command[] = '--user='.(string) $connection['username'];
        }

        $command[] = (string) $connection['database'];

        return $command;
    }

    /**
     * @param  array<string, mixed>  $connection
     * @return array<string, string>
     */
    private function environment(array $connection): array
    {
        $environment = [];

        // Symfony Process merges this array with the parent environment, so
        // only the password override is needed here. It never reaches the
        // command line.
        if (filled($connection['password'] ?? null)) {
            $environment['MYSQL_PWD'] = (string) $connection['password'];
        }

        return $environment;
    }

    /** @return array<string, mixed> */
    private function connection(): array
    {
        $name = (string) config('database.default');
        $connection = config("database.connections.{$name}");

        if (! is_array($connection) || ! in_array($connection['driver'] ?? null, ['mysql', 'mariadb'], true)) {
            throw new BackupException('La restauración solo está disponible para conexiones MySQL o MariaDB.');
        }

        return $connection;
    }

    private function failureMessage(Process $process): string
    {
        $error = trim($process->getErrorOutput());

        if ($error === '') {
            $error = trim($process->getOutput());
        }

        $error = mb_substr($error, 0, 2000);

        return $error === ''
            ? 'mysql terminó con un error desconocido.'
            : 'La restauración falló: '.$error;
    }
}

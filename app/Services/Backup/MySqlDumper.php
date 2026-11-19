<?php

namespace App\Services\Backup;

use App\Contracts\DatabaseDumper;
use App\Exceptions\BackupException;
use Symfony\Component\Process\Process;

/**
 * Dumps the configured MySQL database with the native mysqldump binary.
 *
 * Windows hosts do not expose the MySQL binaries on the PATH, so the absolute
 * path is read from config/support.php and arguments are passed as an array.
 */
class MySqlDumper implements DatabaseDumper
{
    public function dump(): string
    {
        $binary = trim((string) config('support.backup.mysqldump_path'));

        if ($binary === '') {
            throw new BackupException('Configure BACKUP_MYSQLDUMP_PATH con la ruta absoluta de mysqldump.');
        }

        $connection = $this->connection();

        $process = new Process(
            $this->command($binary, $connection),
            base_path(),
            $this->environment($connection),
        );

        $process->setTimeout((float) config('support.backup.timeout', 600));
        $process->setIdleTimeout((float) config('support.backup.timeout', 600));
        $process->run();

        if (! $process->isSuccessful()) {
            throw new BackupException($this->failureMessage($process));
        }

        $output = $process->getOutput();

        if (trim($output) === '') {
            throw new BackupException('mysqldump no generó contenido para el respaldo.');
        }

        return $output;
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
            '--single-transaction',
            '--quick',
            '--no-tablespaces',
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
            throw new BackupException('Los respaldos solo están disponibles para conexiones MySQL o MariaDB.');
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
            ? 'mysqldump terminó con un error desconocido.'
            : 'mysqldump falló: '.$error;
    }
}

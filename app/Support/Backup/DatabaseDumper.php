<?php

namespace App\Support\Backup;

use Illuminate\Database\Connectors\ConnectionFactory;
use PDO;
use Pdo\Mysql;
use RuntimeException;

/**
 * Dump MySQL/MariaDB ke .sql.gz lewat PDO, tanpa mysqldump (sering diblokir di shared hosting).
 * Hanya tabel biasa: aplikasi ini tidak memakai view, trigger, atau stored procedure.
 */
class DatabaseDumper
{
    private const END_MARKER = '-- BACKUP SELESAI';

    private const MAX_STATEMENT_BYTES = 512 * 1024;

    public function __construct(private ConnectionFactory $factory) {}

    /** Menulis ke file .tmp, memeriksanya, baru memberi nama akhir: file bernama akhir selalu lengkap. */
    public function dump(string $target): void
    {
        $tmp = $target.'.tmp';

        try {
            $this->write($tmp);
            $this->assertComplete($tmp);
            chmod($tmp, 0600);
            if (! rename($tmp, $target)) {
                throw new RuntimeException("Gagal menyimpan $target");
            }
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
    }

    public function assertComplete(string $file): void
    {
        $gz = gzopen($file, 'rb');
        if (! $gz) {
            throw new RuntimeException("Backup tidak bisa dibaca: $file");
        }

        $tail = '';
        while (! gzeof($gz)) {
            $chunk = gzread($gz, 1 << 20);
            if ($chunk === false || $chunk === '') {
                break;
            }
            $tail = substr($tail.$chunk, -200);
        }
        gzclose($gz);

        if (! str_contains($tail, "\n".self::END_MARKER)) {
            throw new RuntimeException("Backup tidak lengkap: $file");
        }
    }

    private function write(string $file): void
    {
        $pdo = $this->connect();
        $gz = gzopen($file, 'wb6');
        if (! $gz) {
            throw new RuntimeException("Tidak bisa menulis $file");
        }

        try {
            // Semua tabel dibaca dari satu titik waktu, tanpa mengunci operator yang sedang menginput.
            $pdo->exec('SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ');
            $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');

            $this->put($gz, '-- Backup '.config('app.name').' '.now()->toIso8601String()."\n"
                ."-- PERHATIAN: tabel dengan nama sama di database tujuan akan DITIMPA.\n\n"
                ."SET NAMES utf8mb4;\nSET TIME_ZONE = '+00:00';\nSET FOREIGN_KEY_CHECKS = 0;\n"
                ."SET UNIQUE_CHECKS = 0;\nSET SQL_MODE = 'NO_AUTO_VALUE_ON_ZERO';\n");

            $tables = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_COLUMN);
            if ($tables === []) {
                throw new RuntimeException('Database tidak berisi tabel');
            }

            $rows = 0;
            foreach ($tables as $table) {
                $rows += $this->writeTable($pdo, $gz, $table);
            }

            $this->put($gz, "\nSET FOREIGN_KEY_CHECKS = 1;\nSET UNIQUE_CHECKS = 1;\n"
                .self::END_MARKER.' tabel='.count($tables)." baris=$rows\n");

            // Wajib: transaksi yang dibiarkan terbuka menahan ALTER/DROP TABLE dari koneksi lain.
            $pdo->exec('COMMIT');
        } finally {
            $closed = gzclose($gz);
        }

        if (! $closed) {
            throw new RuntimeException("Gagal menutup $file (disk penuh?)");
        }
    }

    private function writeTable(PDO $pdo, $gz, string $table): int
    {
        $name = $this->identifier($table);
        $create = $pdo->query("SHOW CREATE TABLE $name")->fetch(PDO::FETCH_NUM)[1];
        $this->put($gz, "\nDROP TABLE IF EXISTS $name;\n$create;\n");

        if (in_array($table, config('backup.structure_only'), true)) {
            return 0;
        }

        $columns = [];
        $binary = [];
        foreach ($pdo->query("SHOW COLUMNS FROM $name")->fetchAll(PDO::FETCH_ASSOC) as $column) {
            // Kolom generated dihitung ulang oleh database; DEFAULT_GENERATED hanya nilai bawaan biasa.
            if (preg_match('/\b(VIRTUAL|STORED|PERSISTENT) GENERATED\b/i', $column['Extra'])) {
                continue;
            }
            $columns[] = $this->identifier($column['Field']);
            $binary[] = (bool) preg_match('/^(bit|binary|varbinary|\w*blob|geometry|point)/i', $column['Type']);
        }

        $list = implode(', ', $columns);
        $prefix = "INSERT INTO $name ($list) VALUES\n";
        $buffer = '';
        $count = 0;

        $statement = $pdo->query("SELECT $list FROM $name");
        while ($row = $statement->fetch(PDO::FETCH_NUM)) {
            $values = [];
            foreach ($row as $i => $value) {
                $values[] = match (true) {
                    $value === null => 'NULL',
                    $binary[$i] => $value === '' ? "''" : '0x'.bin2hex((string) $value),
                    default => $pdo->quote((string) $value),
                };
            }
            $buffer .= ($buffer === '' ? $prefix : ",\n").'('.implode(', ', $values).')';
            $count++;

            if (strlen($buffer) >= self::MAX_STATEMENT_BYTES) {
                $this->put($gz, $buffer.";\n");
                $buffer = '';
            }
        }
        $statement->closeCursor();

        if ($buffer !== '') {
            $this->put($gz, $buffer.";\n");
        }

        return $count;
    }

    /** Koneksi sendiri supaya transaksi dan pengaturan sesi tidak mengganggu koneksi aplikasi. */
    private function connect(): PDO
    {
        $config = config('database.connections.'.config('database.default'));
        if (! in_array($config['driver'], ['mysql', 'mariadb'], true)) {
            throw new RuntimeException("Backup hanya mendukung MySQL/MariaDB, bukan {$config['driver']}");
        }

        $pdo = $this->factory->make($config, 'backup')->getPdo();
        // Baris dibaca satu per satu, jadi memori tidak ikut membesar bersama tabel.
        $pdo->setAttribute(PHP_VERSION_ID >= 80500 ? Mysql::ATTR_USE_BUFFERED_QUERY : PDO::MYSQL_ATTR_USE_BUFFERED_QUERY, false);
        $pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, true);
        $pdo->exec("SET TIME_ZONE = '+00:00'");

        return $pdo;
    }

    private function identifier(string $name): string
    {
        return '`'.str_replace('`', '``', $name).'`';
    }

    private function put($gz, string $data): void
    {
        if (gzwrite($gz, $data) !== strlen($data)) {
            throw new RuntimeException('Gagal menulis backup (disk penuh?)');
        }
    }
}

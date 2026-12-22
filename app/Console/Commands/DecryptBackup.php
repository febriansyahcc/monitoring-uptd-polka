<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupCipher;
use Illuminate\Console\Command;
use Throwable;

class DecryptBackup extends Command
{
    protected $signature = 'backup:decrypt {file : File .sql.gz.enc yang diunduh dari R2}';

    protected $description = 'Buka enkripsi backup dari R2 menjadi .sql.gz (tidak menyentuh database)';

    public function handle(): int
    {
        $file = $this->argument('file');
        $target = preg_replace('/\.enc$/', '', $file);

        if (! is_file($file) || $target === $file) {
            $this->error('File .enc tidak ditemukan: '.$file);

            return self::FAILURE;
        }
        if (file_exists($target)) {
            $this->error("$target sudah ada, tidak ditimpa.");

            return self::FAILURE;
        }

        try {
            $plain = (new BackupCipher(config('backup.encryption_key')))->decrypt(file_get_contents($file));
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        if (file_put_contents($target, $plain) !== strlen($plain)) {
            $this->error("Gagal menulis $target");

            return self::FAILURE;
        }
        $this->info("Tersimpan: $target");

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Support\Backup\BackupManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Throwable;

class BackupDatabase extends Command
{
    protected $signature = 'backup:database
        {--terjadwal : Untuk cron tiap jam: hanya membuat backup bila hari ini belum ada, dan menyusulkan kiriman R2 yang gagal}';

    protected $description = 'Backup database ke server, lalu kirim salinan terenkripsi ke Cloudflare R2';

    public function handle(BackupManager $backups): int
    {
        $failed = false;

        try {
            $ran = $backups->exclusively(function () use ($backups, &$failed) {
                if (! $this->option('terjadwal') || $backups->isDue()) {
                    // Kegagalan di sini tidak boleh menghalangi pengiriman backup sebelumnya.
                    $failed = ! $this->attempt('Backup database gagal', function () use ($backups) {
                        $this->info('Backup tersimpan: '.$backups->create());
                    });
                }

                $failed = ! $this->attempt('Pengiriman backup ke R2 gagal', function () use ($backups) {
                    foreach ($backups->uploadPending() as $name) {
                        $this->info("Terkirim ke R2: $name");
                    }
                }) || $failed;
            });
        } catch (Throwable $e) {
            return $this->attempt('Backup database gagal', fn () => throw $e) ? self::SUCCESS : self::FAILURE;
        }

        if (! $ran) {
            $this->warn('Backup lain sedang berjalan, dilewati.');
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    private function attempt(string $message, callable $callback): bool
    {
        try {
            $callback();

            return true;
        } catch (Throwable $e) {
            Log::error($message, ['exception' => $e]);
            $this->error("$message: {$e->getMessage()}");

            return false;
        }
    }
}

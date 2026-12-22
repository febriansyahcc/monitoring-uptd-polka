<?php

namespace App\Support\Backup;

use RuntimeException;

/**
 * Isi folder backup:
 *   harian/db-2026-12-22_010000.sql.gz    setiap backup
 *   bulanan/db-2026-12.sql.gz             salinan backup pertama tiap bulan
 *   <file>.r2                             penanda bahwa file itu sudah terkirim ke R2
 */
class BackupManager
{
    public function __construct(private DatabaseDumper $dumper) {}

    /**
     * Menjalankan $callback bila tidak ada proses backup lain; false bila sedang ada.
     */
    public function exclusively(callable $callback): bool
    {
        foreach (['harian', 'bulanan'] as $dir) {
            if (! is_dir($this->path($dir)) && ! mkdir($this->path($dir), 0700, true)) {
                throw new RuntimeException('Tidak bisa membuat folder '.$this->path($dir));
            }
        }

        $lock = fopen($this->path('.lock'), 'c');
        if (! $lock) {
            throw new RuntimeException('Tidak bisa menulis di '.$this->path());
        }

        try {
            if (! flock($lock, LOCK_EX | LOCK_NB)) {
                return false;
            }
            $callback();

            return true;
        } finally {
            fclose($lock);
        }
    }

    public function isDue(): bool
    {
        return now()->format('H:i') >= config('backup.time')
            && glob($this->path('harian/db-'.now()->format('Y-m-d').'_*.sql.gz')) === [];
    }

    public function create(): string
    {
        $file = $this->path('harian/db-'.now()->format('Y-m-d_His').'.sql.gz');
        $this->dumper->dump($file);

        $monthly = $this->path('bulanan/db-'.now()->format('Y-m').'.sql.gz');
        if (! is_file($monthly)) {
            if (! copy($file, $monthly.'.tmp') || ! rename($monthly.'.tmp', $monthly)) {
                throw new RuntimeException('Gagal menyimpan backup bulanan');
            }
            chmod($monthly, 0600);
        }

        $this->prune();

        return $file;
    }

    /**
     * Mengirim semua backup yang belum terkirim, jadi kegagalan sebelumnya otomatis disusulkan.
     *
     * @return list<string> nama file yang baru terkirim
     */
    public function uploadPending(): array
    {
        $r2 = new R2Uploader(config('backup.r2'));
        if (! $r2->enabled()) {
            return [];
        }

        $cipher = new BackupCipher(config('backup.encryption_key'));
        $sent = [];
        foreach (['bulanan', 'harian'] as $dir) {
            foreach (glob($this->path("$dir/db-*.sql.gz")) as $file) {
                if (is_file($file.'.r2')) {
                    continue;
                }
                $name = $dir.'/'.basename($file);
                $r2->put($name.'.enc', $cipher->encrypt(file_get_contents($file)));
                file_put_contents($file.'.r2', now()->toIso8601String());
                $sent[] = $name;
            }
        }

        return $sent;
    }

    /** Menyimpan semua backup dari N tanggal terakhir yang punya backup, bukan N hari kalender. */
    private function prune(): void
    {
        // Panjang "db-YYYY-MM-DD" dan "db-YYYY-MM"
        foreach (['harian' => [13, 'keep_daily'], 'bulanan' => [10, 'keep_monthly']] as $dir => [$length, $setting]) {
            $groups = [];
            foreach (glob($this->path("$dir/db-*.sql.gz")) as $file) {
                $groups[substr(basename($file), 0, $length)][] = $file;
            }
            krsort($groups);

            foreach (array_slice($groups, max(1, config("backup.$setting"))) as $files) {
                foreach ($files as $file) {
                    unlink($file);
                    if (is_file($file.'.r2')) {
                        unlink($file.'.r2');
                    }
                }
            }
        }
    }

    private function path(string $relative = ''): string
    {
        return rtrim(config('backup.path'), '/\\').'/'.$relative;
    }
}

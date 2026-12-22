<?php

namespace App\Support\Backup;

use RuntimeException;

/**
 * AES-256-CBC dengan format `openssl enc`, supaya backup tetap bisa dibuka tanpa aplikasi ini:
 *   openssl enc -d -aes-256-cbc -pbkdf2 -iter 200000 -md sha256 -in x.sql.gz.enc -out x.sql.gz
 */
class BackupCipher
{
    private const ITERATIONS = 200000;

    private string $passphrase;

    public function __construct(?string $passphrase)
    {
        if (strlen((string) $passphrase) < 32) {
            throw new RuntimeException('BACKUP_ENCRYPTION_KEY belum diisi atau kurang dari 32 karakter');
        }
        $this->passphrase = $passphrase;
    }

    public function encrypt(string $plain): string
    {
        $salt = random_bytes(8);
        [$key, $iv] = $this->derive($salt);

        return 'Salted__'.$salt.openssl_encrypt($plain, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
    }

    public function decrypt(string $data): string
    {
        if (! str_starts_with($data, 'Salted__')) {
            throw new RuntimeException('Bukan file backup terenkripsi');
        }

        [$key, $iv] = $this->derive(substr($data, 8, 8));
        $plain = openssl_decrypt(substr($data, 16), 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);

        // Kunci salah kadang lolos pemeriksaan padding, jadi pastikan hasilnya memang gzip.
        if ($plain === false || ! str_starts_with($plain, "\x1f\x8b")) {
            throw new RuntimeException('Kunci salah atau file rusak');
        }

        return $plain;
    }

    /** @return array{string, string} */
    private function derive(string $salt): array
    {
        $bytes = hash_pbkdf2('sha256', $this->passphrase, $salt, self::ITERATIONS, 48, true);

        return [substr($bytes, 0, 32), substr($bytes, 32)];
    }
}

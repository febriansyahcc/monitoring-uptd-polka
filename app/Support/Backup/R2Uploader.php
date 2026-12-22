<?php

namespace App\Support\Backup;

use DateTimeInterface;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Unggah ke Cloudflare R2 lewat API S3 (AWS Signature V4). Sengaja tanpa AWS SDK karena hanya butuh PUT,
 * dan sengaja tidak bisa menghapus: retensi di R2 diatur lifecycle rule bucket.
 */
class R2Uploader
{
    /** @param array{endpoint: ?string, bucket: ?string, key: ?string, secret: ?string} $config */
    public function __construct(private array $config) {}

    /** False bila semua kosong (R2 memang tidak dipakai); isian yang tanggung dianggap salah konfigurasi. */
    public function enabled(): bool
    {
        $filled = array_filter($this->config);
        if ($filled === []) {
            return false;
        }
        if (count($filled) < count($this->config)) {
            throw new RuntimeException('Konfigurasi BACKUP_R2_* belum lengkap');
        }
        if (! preg_match('#^https://[^/]+/?$#', $this->config['endpoint'])) {
            throw new RuntimeException('BACKUP_R2_ENDPOINT harus berbentuk https://<account-id>.r2.cloudflarestorage.com');
        }

        return true;
    }

    public function put(string $key, string $contents): void
    {
        $endpoint = rtrim($this->config['endpoint'], '/');
        $path = '/'.implode('/', array_map('rawurlencode', explode('/', $this->config['bucket'].'/'.$key)));
        $headers = $this->sign('PUT', $path, ['host' => substr($endpoint, 8)], hash('sha256', $contents), now(), 'auto');

        Http::withHeaders($headers)
            ->connectTimeout(15)
            ->timeout(120)
            ->retry(3, 2000)
            ->withBody($contents, 'application/octet-stream')
            ->put($endpoint.$path)
            ->throw();
    }

    /**
     * @param  array<string, string>  $headers  nama huruf kecil
     * @return array<string, string>
     */
    public function sign(string $method, string $path, array $headers, string $payloadHash, DateTimeInterface $time, string $region): array
    {
        $timestamp = gmdate('Ymd\THis\Z', $time->getTimestamp());
        $date = substr($timestamp, 0, 8);
        $headers += ['x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $timestamp];
        ksort($headers);

        $canonical = '';
        foreach ($headers as $name => $value) {
            $canonical .= "$name:$value\n";
        }
        $signed = implode(';', array_keys($headers));
        $scope = "$date/$region/s3/aws4_request";
        $request = "$method\n$path\n\n$canonical\n$signed\n$payloadHash";
        $toSign = "AWS4-HMAC-SHA256\n$timestamp\n$scope\n".hash('sha256', $request);

        $key = 'AWS4'.$this->config['secret'];
        foreach ([$date, $region, 's3', 'aws4_request'] as $part) {
            $key = hash_hmac('sha256', $part, $key, true);
        }

        $headers['Authorization'] = "AWS4-HMAC-SHA256 Credential={$this->config['key']}/$scope,"
            ."SignedHeaders=$signed,Signature=".hash_hmac('sha256', $toSign, $key);

        return $headers;
    }
}

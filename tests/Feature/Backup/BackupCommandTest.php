<?php

namespace Tests\Feature\Backup;

use App\Support\Backup\BackupCipher;
use App\Support\Backup\DatabaseDumper;
use App\Support\Backup\R2Uploader;
use Carbon\Carbon;
use DateTimeImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use RuntimeException;
use Tests\TestCase;

class BackupCommandTest extends TestCase
{
    use RefreshDatabase;

    private const KEY = '0123456789abcdef0123456789abcdef';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/pln-backup-'.bin2hex(random_bytes(6));
        config([
            'backup.path' => $this->dir,
            'backup.time' => '01:00',
            'backup.keep_daily' => 14,
            'backup.keep_monthly' => 6,
            'backup.encryption_key' => self::KEY,
            'backup.r2' => ['endpoint' => null, 'bucket' => null, 'key' => null, 'secret' => null],
        ]);
        Http::preventStrayRequests();
        Sleep::fake();
        Carbon::setTestNow('2026-12-22 01:00:00');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    private function enableR2(): void
    {
        config(['backup.r2' => [
            'endpoint' => 'https://akun.r2.cloudflarestorage.com', 'bucket' => 'pln', 'key' => 'id', 'secret' => 'rahasia',
        ]]);
    }

    /** @return list<string> */
    private function files(string $pattern): array
    {
        return array_map('basename', glob("$this->dir/$pattern"));
    }

    public function test_creates_daily_and_monthly_backup_without_r2(): void
    {
        $this->artisan('backup:database')->assertSuccessful();

        $this->assertSame(['db-2026-12-22_010000.sql.gz'], $this->files('harian/*'));
        $this->assertSame(['db-2026-12.sql.gz'], $this->files('bulanan/*'));
        Http::assertNothingSent();
    }

    public function test_scheduled_run_makes_one_backup_per_day_after_the_configured_time(): void
    {
        Carbon::setTestNow('2026-12-22 00:59:00');
        $this->artisan('backup:database --terjadwal')->assertSuccessful();
        $this->assertCount(0, $this->files('harian/*'));

        foreach (['01:00', '02:00', '23:00'] as $time) {
            Carbon::setTestNow("2026-12-22 $time:00");
            $this->artisan('backup:database --terjadwal')->assertSuccessful();
        }
        $this->assertSame(['db-2026-12-22_010000.sql.gz'], $this->files('harian/*'));
    }

    public function test_retention_keeps_latest_dates_and_months(): void
    {
        File::ensureDirectoryExists("$this->dir/harian");
        File::ensureDirectoryExists("$this->dir/bulanan");
        for ($d = 1; $d <= 20; $d++) {
            $name = sprintf('%s/harian/db-2026-11-%02d_010000.sql.gz', $this->dir, $d);
            touch($name);
            touch("$name.r2");
        }
        touch("$this->dir/harian/db-2026-11-20_090000.sql.gz"); // backup manual, tanggal sama
        for ($m = 1; $m <= 9; $m++) {
            touch(sprintf('%s/bulanan/db-2026-%02d.sql.gz', $this->dir, $m));
        }

        $this->artisan('backup:database')->assertSuccessful();

        $daily = $this->files('harian/*.sql.gz');
        $this->assertCount(15, $daily);
        $this->assertSame('db-2026-11-08_010000.sql.gz', $daily[0]);
        $this->assertCount(13, $this->files('harian/*.r2'));
        $this->assertSame(
            ['db-2026-05.sql.gz', 'db-2026-06.sql.gz', 'db-2026-07.sql.gz', 'db-2026-08.sql.gz', 'db-2026-09.sql.gz', 'db-2026-12.sql.gz'],
            $this->files('bulanan/*'),
        );
    }

    public function test_failed_dump_keeps_old_backups_and_leaves_no_partial_file(): void
    {
        $this->artisan('backup:database')->assertSuccessful();
        Carbon::setTestNow('2026-12-23 01:00:00');
        config(['database.connections.mysql.database' => 'database_yang_tidak_ada']);

        $this->artisan('backup:database')->assertFailed();

        $this->assertSame(['db-2026-12-22_010000.sql.gz'], $this->files('harian/*'));
    }

    public function test_truncated_backup_is_rejected(): void
    {
        $this->artisan('backup:database')->assertSuccessful();
        $file = "$this->dir/harian/db-2026-12-22_010000.sql.gz";
        file_put_contents($file, substr(file_get_contents($file), 0, -300));

        $this->expectException(RuntimeException::class);
        app(DatabaseDumper::class)->assertComplete($file);
    }

    public function test_uploads_encrypted_copies_once(): void
    {
        $this->enableR2();
        Http::fake(['*' => Http::response()]);

        $this->artisan('backup:database')->assertSuccessful();
        $this->artisan('backup:database --terjadwal')->assertSuccessful();

        Http::assertSentCount(2);
        Http::assertSent(function (Request $request) {
            if ($request->url() !== 'https://akun.r2.cloudflarestorage.com/pln/harian/db-2026-12-22_010000.sql.gz.enc') {
                return false;
            }
            $local = file_get_contents("$this->dir/harian/db-2026-12-22_010000.sql.gz");

            return $request->method() === 'PUT'
                && str_starts_with($request->body(), 'Salted__')
                && (new BackupCipher(self::KEY))->decrypt($request->body()) === $local
                && $request->header('x-amz-content-sha256')[0] === hash('sha256', $request->body());
        });
    }

    public function test_failed_upload_keeps_local_backup_and_is_retried_next_run(): void
    {
        $this->enableR2();
        $online = false;
        Http::fake(function () use (&$online) {
            return Http::response('', $online ? 200 : 503);
        });

        $this->artisan('backup:database --terjadwal')->assertFailed();
        $this->assertCount(1, $this->files('harian/*.sql.gz'));
        $this->assertCount(0, $this->files('*/*.r2'));

        $online = true;
        Carbon::setTestNow('2026-12-22 02:00:00');
        $this->artisan('backup:database --terjadwal')->assertSuccessful();
        $this->assertCount(1, $this->files('harian/*.sql.gz'));
        $this->assertCount(2, $this->files('*/*.r2'));
    }

    public function test_never_uploads_without_encryption_key_or_with_partial_config(): void
    {
        $this->enableR2();
        config(['backup.encryption_key' => null]);
        $this->artisan('backup:database')->assertFailed();

        config(['backup.encryption_key' => self::KEY, 'backup.r2.secret' => null]);
        $this->artisan('backup:database')->assertFailed();

        Http::assertNothingSent();
    }

    public function test_decrypt_command_restores_the_file_and_rejects_a_wrong_key(): void
    {
        File::ensureDirectoryExists($this->dir);
        $plain = gzencode('isi backup');
        file_put_contents("$this->dir/a.sql.gz.enc", (new BackupCipher(self::KEY))->encrypt($plain));

        config(['backup.encryption_key' => strrev(self::KEY)]);
        $this->artisan('backup:decrypt', ['file' => "$this->dir/a.sql.gz.enc"])->assertFailed();
        $this->assertFileDoesNotExist("$this->dir/a.sql.gz");

        config(['backup.encryption_key' => self::KEY]);
        $this->artisan('backup:decrypt', ['file' => "$this->dir/a.sql.gz.enc"])->assertSuccessful();
        $this->assertSame($plain, file_get_contents("$this->dir/a.sql.gz"));
    }

    /** Contoh "PUT Object" dari dokumentasi AWS Signature V4 untuk S3. */
    public function test_signature_matches_the_official_aws_example(): void
    {
        $uploader = new R2Uploader([
            'endpoint' => null, 'bucket' => null,
            'key' => 'AKIAIOSFODNN7EXAMPLE', 'secret' => 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY',
        ]);

        $headers = $uploader->sign('PUT', '/test%24file.text', [
            'host' => 'examplebucket.s3.amazonaws.com',
            'date' => 'Fri, 24 May 2013 00:00:00 GMT',
            'x-amz-storage-class' => 'REDUCED_REDUNDANCY',
        ], hash('sha256', 'Welcome to Amazon S3.'), new DateTimeImmutable('2013-05-24T00:00:00Z'), 'us-east-1');

        $this->assertStringEndsWith(
            'Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd',
            $headers['Authorization'],
        );
    }
}

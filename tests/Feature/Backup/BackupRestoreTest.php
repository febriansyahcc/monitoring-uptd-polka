<?php

namespace Tests\Feature\Backup;

use App\Support\Backup\DatabaseDumper;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Bukti bahwa hasil backup benar-benar bisa dipulihkan ke database kosong. */
class BackupRestoreTest extends TestCase
{
    use RefreshDatabase;

    /** Dump memakai koneksi sendiri, jadi data harus benar-benar tersimpan (tanpa transaksi test). */
    protected array $connectionsToTransact = [];

    private string $file;

    private string $restored;

    protected function setUp(): void
    {
        parent::setUp();
        $this->file = sys_get_temp_dir().'/pln-restore-'.bin2hex(random_bytes(6)).'.sql.gz';
        $this->restored = DB::getDatabaseName().'_restore';
    }

    protected function tearDown(): void
    {
        DB::statement("DROP DATABASE IF EXISTS `$this->restored`");
        DB::statement('DROP TABLE IF EXISTS backup_probe');
        if (is_file($this->file)) {
            unlink($this->file);
        }
        RefreshDatabaseState::$migrated = false; // data test ini tersimpan; test berikutnya mulai bersih
        parent::tearDown();
    }

    public function test_backup_restores_every_table_exactly(): void
    {
        $this->seed(UserSeeder::class);
        DB::table('sessions')->insert(['id' => 'sesi', 'payload' => 'x', 'last_activity' => 1]);
        DB::statement('CREATE TABLE backup_probe (id INT PRIMARY KEY AUTO_INCREMENT, teks TEXT NULL, biner VARBINARY(20) NULL,
            angka DECIMAL(15,2) NULL, waktu TIMESTAMP NULL, dobel DECIMAL(16,2) AS (angka * 2) STORED) CHARSET utf8mb4');
        DB::table('backup_probe')->insert([
            ['teks' => "O'Brien \\ \"kutip\";\nbaris 2;\r\n-- é 😀", 'biner' => "\x00\xff'\\", 'angka' => '1234567890123.45', 'waktu' => '2026-12-22 01:00:00'],
            ['teks' => '', 'biner' => '', 'angka' => '-0.10', 'waktu' => null],
            ['teks' => null, 'biner' => null, 'angka' => null, 'waktu' => null],
        ]);
        // Lebih besar dari satu statement INSERT
        DB::table('backup_probe')->insert(array_map(fn ($i) => ['teks' => str_repeat("baris $i ", 500)], range(1, 300)));

        app(DatabaseDumper::class)->dump($this->file);

        // Dump tidak boleh meninggalkan transaksi terbuka yang mengunci tabel dari migration.
        DB::statement('SET SESSION lock_wait_timeout = 3');
        DB::statement('ALTER TABLE backup_probe COMMENT = "bebas kunci"');
        app(DatabaseDumper::class)->dump($this->file);
        $this->restore();

        $source = DB::getDatabaseName();
        $tables = array_map(fn ($row) => array_values((array) $row)[0], DB::select('SHOW TABLES'));
        $this->assertContains('users', $tables);
        $this->assertGreaterThan(0, DB::table('users')->count());

        foreach ($tables as $table) {
            $this->assertEquals(
                $this->structure($source, $table),
                $this->structure($this->restored, $table),
                "Struktur $table berbeda",
            );
            if ($table === 'sessions') {
                $this->assertSame(0, DB::table("$this->restored.$table")->count());

                continue;
            }
            $this->assertEquals(
                DB::select("SELECT * FROM `$source`.`$table` ORDER BY 1"),
                DB::select("SELECT * FROM `$this->restored`.`$table` ORDER BY 1"),
                "Isi $table berbeda",
            );
        }
    }

    /** MySQL kadang menulis charset kolom secara eksplisit walau sama dengan charset tabel. */
    private function structure(string $database, string $table): string
    {
        return str_replace(' CHARACTER SET utf8mb4', '', DB::selectOne("SHOW CREATE TABLE `$database`.`$table`")->{'Create Table'});
    }

    private function restore(): void
    {
        DB::statement("DROP DATABASE IF EXISTS `$this->restored`");
        DB::statement("CREATE DATABASE `$this->restored` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        config(['database.connections.restore' => ['database' => $this->restored] + config('database.connections.'.config('database.default'))]);

        // Baris baru di dalam nilai selalu ditulis sebagai \n, jadi ";" di akhir baris pasti akhir statement.
        $pdo = DB::connection('restore')->getPdo();
        foreach (explode(";\n", gzdecode(file_get_contents($this->file))) as $statement) {
            if (trim($statement) !== '' && ! str_starts_with($statement, '-- BACKUP SELESAI')) {
                $pdo->exec($statement);
            }
        }
        DB::purge('restore');
    }
}

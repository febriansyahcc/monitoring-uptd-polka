<?php

return [

    // Di luar folder publik; subfolder harian/ dan bulanan/ dibuat otomatis.
    'path' => env('BACKUP_PATH') ?: storage_path('app/private/backups'),

    // Jam mulai backup harian (zona waktu APP_TIMEZONE), dipakai oleh `backup:database --terjadwal`.
    'time' => env('BACKUP_TIME', '01:00'),

    // Retensi di server. Retensi di R2 diatur lewat lifecycle rule bucket, bukan oleh aplikasi.
    'keep_daily' => (int) env('BACKUP_KEEP_DAILY', 14),
    'keep_monthly' => (int) env('BACKUP_KEEP_MONTHLY', 6),

    // Hanya strukturnya yang dibackup: isinya sementara dan tidak berguna setelah pemulihan.
    'structure_only' => ['sessions', 'cache', 'cache_locks'],

    // Wajib bila R2 aktif. Simpan juga di luar server: tanpa kunci ini salinan di R2 tidak bisa dibuka.
    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    // Kosongkan semua untuk menonaktifkan pengiriman ke R2.
    'r2' => [
        'endpoint' => env('BACKUP_R2_ENDPOINT'),
        'bucket' => env('BACKUP_R2_BUCKET'),
        'key' => env('BACKUP_R2_ACCESS_KEY_ID'),
        'secret' => env('BACKUP_R2_SECRET_ACCESS_KEY'),
    ],

];

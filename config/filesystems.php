<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Default Filesystem Disk
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default filesystem disk that should be used
    | by the framework. The "local" disk, as well as a variety of cloud
    | based disks are available to your application for file storage.
    |
    */

    'default' => env('FILESYSTEM_DISK', 'local'),

    /*
    |--------------------------------------------------------------------------
    | Filesystem Disks
    |--------------------------------------------------------------------------
    |
    | Below you may configure as many filesystem disks as necessary, and you
    | may even configure multiple disks for the same driver. Examples for
    | most supported storage drivers are configured here for reference.
    |
    | Supported drivers: "local", "ftp", "sftp", "s3"
    |
    */

    'disks' => [

        'local' => [
            'driver' => 'local',
            'root' => storage_path('app/private'),
            'serve' => true,
            'throw' => false,
            'report' => false,
        ],

        // DOC: dokumen privat. Tanpa `url`/`serve`: tidak ada tautan publik; akses hanya lewat rute aplikasi (izin + tautan bertanda tangan berumur pendek).
        'documents' => [
            'driver' => 'local',
            'root' => env('DOCUMENTS_ROOT', storage_path('app/private/documents')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // ATT: selfie dan bukti koreksi. Privat, tanpa URL publik; diakses lewat rute berizin dan bertanda tangan.
        'attendance' => [
            'driver' => 'local',
            'root' => env('ATTENDANCE_FILES_ROOT', storage_path('app/private/attendance')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // LEV: lampiran cuti (mis. surat). Privat, tanpa URL publik.
        'leave' => [
            'driver' => 'local',
            'root' => env('LEAVE_FILES_ROOT', storage_path('app/private/leave')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // OVT: bukti realisasi lembur manual. Privat, tanpa URL publik.
        'overtime' => [
            'driver' => 'local',
            'root' => env('OVERTIME_FILES_ROOT', storage_path('app/private/overtime')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // WRK: foto bukti laporan kerja. Privat, tanpa URL publik.
        'work' => [
            'driver' => 'local',
            'root' => env('WORK_FILES_ROOT', storage_path('app/private/work')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Bukti penilaian kinerja (PER): privat, tanpa URL publik.
        'performance' => [
            'driver' => 'local',
            'root' => env('PERFORMANCE_FILES_ROOT', storage_path('app/private/performance')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // CV pelamar (CAR): privat, tanpa URL publik.
        'career' => [
            'driver' => 'local',
            'root' => env('CAREER_FILES_ROOT', storage_path('app/private/career')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        // Bukti tanda tangan kontrak (CTR): privat.
        'contract' => [
            'driver' => 'local',
            'root' => env('CONTRACT_FILES_ROOT', storage_path('app/private/contract')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'helpdesk' => [
            'driver' => 'local',
            'root' => env('HELPDESK_FILES_ROOT', storage_path('app/private/helpdesk')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'report' => [
            'driver' => 'local',
            'root' => env('REPORT_FILES_ROOT', storage_path('app/private/report')),
            'visibility' => 'private',
            'throw' => true,
            'report' => false,
        ],

        'training' => [
            'driver' => 'local',
            'root' => env('TRAINING_FILES_ROOT', storage_path('app/private/training')),
            'visibility' => 'private',
            'throw' => true,
            'training' => false,
        ],

        'asset' => [
            'driver' => 'local',
            'root' => env('ASSET_FILES_ROOT', storage_path('app/private/asset')),
            'visibility' => 'private',
            'throw' => true,
            'asset' => false,
        ],

        'reimbursement' => [
            'driver' => 'local',
            'root' => env('REIMBURSEMENT_FILES_ROOT', storage_path('app/private/reimbursement')),
            'visibility' => 'private',
            'throw' => true,
            'reimbursement' => false,
        ],

        'public' => [
            'driver' => 'local',
            'root' => storage_path('app/public'),
            'url' => rtrim(env('APP_URL', 'http://localhost'), '/').'/storage',
            'visibility' => 'public',
            'throw' => false,
            'report' => false,
        ],

        's3' => [
            'driver' => 's3',
            'key' => env('AWS_ACCESS_KEY_ID'),
            'secret' => env('AWS_SECRET_ACCESS_KEY'),
            'region' => env('AWS_DEFAULT_REGION'),
            'bucket' => env('AWS_BUCKET'),
            'url' => env('AWS_URL'),
            'endpoint' => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw' => false,
            'report' => false,
        ],

    ],

    /*
    |--------------------------------------------------------------------------
    | Symbolic Links
    |--------------------------------------------------------------------------
    |
    | Here you may configure the symbolic links that will be created when the
    | `storage:link` Artisan command is executed. The array keys should be
    | the locations of the links and the values should be their targets.
    |
    */

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],

];

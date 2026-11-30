<?php

return [
    'events' => [
        'trn' => [
            'training' => [
                'assigned' => [
                    'title' => 'Pelatihan ditugaskan',
                    'body' => 'Anda ditugaskan mengikuti pelatihan :request.',
                ],
            ],
            'certificate' => [
                'expiring' => [
                    'title' => 'Sertifikat perlu diperbarui',
                    'body' => 'Sertifikat :request akan atau sudah berakhir.',
                ],
            ],
        ],
        'rei' => [
            'claim' => [
                'paid' => [
                    'title' => 'Klaim dibayar',
                    'body' => 'Klaim :request sudah dibayar.',
                ],
            ],
        ],
        'hlp' => [
            'ticket' => [
                'new' => [
                    'title' => 'Tiket baru',
                    'body' => 'Tiket :request masuk ke antrean Anda.',
                ],
                'reply' => [
                    'title' => 'Balasan tiket',
                    'body' => 'Ada balasan pada tiket :request.',
                ],
                'assigned' => [
                    'title' => 'Tiket ditugaskan',
                    'body' => 'Tiket :request ditugaskan kepada Anda.',
                ],
                'status' => [
                    'title' => 'Status tiket berubah',
                    'body' => 'Status tiket :request berubah.',
                ],
                'escalated' => [
                    'title' => 'Tiket dieskalasi',
                    'body' => 'Tiket :request memerlukan perhatian.',
                ],
            ],
        ],
        'pay' => [
            'slip' => [
                'published' => [
                    'title' => 'Slip gaji tersedia',
                    'body' => 'Slip gaji Anda sudah dapat dilihat.',
                ],
            ],
        ],
        'ctr' => [
            'contract' => [
                'sent' => [
                    'title' => 'Kontrak terkirim',
                    'body' => 'Ada kontrak untuk Anda. Buka Kontrak.',
                ],
                'expiring' => [
                    'title' => 'Kontrak akan berakhir',
                    'body' => 'Ada kontrak yang akan berakhir. Buka Kontrak.',
                ],
            ],
        ],
        'car' => [
            'interview' => [
                'scheduled' => [
                    'title' => 'Jadwal wawancara',
                    'body' => 'Ada jadwal wawancara untuk lamaran Anda. Buka Lamaran Saya.',
                ],
            ],
            'offer' => [
                'available' => [
                    'title' => 'Penawaran kerja',
                    'body' => 'Ada penawaran untuk lamaran Anda. Buka Lamaran Saya.',
                ],
            ],
            'application' => [
                'received' => [
                    'title' => 'Lamaran diterima',
                    'body' => 'Lamaran Anda sudah kami terima. Buka Lamaran Saya untuk melihat nomor referensinya.',
                ],
            ],
        ],
        'per' => [
            'review' => [
                'published' => [
                    'title' => 'Hasil penilaian tersedia',
                    'body' => 'Hasil penilaian kinerja Anda sudah dapat dilihat.',
                ],
            ],
        ],
        'shf' => [
            'schedule' => [
                'published' => [
                    'title' => 'Jadwal terbit',
                    'body' => ':count tanggal jadwal Anda diterbitkan atau diubah. Buka Jadwal untuk melihatnya.',
                ],
            ],
            'shift' => [
                'reminder' => [
                    'title' => 'Pengingat shift',
                    'body' => 'Anda punya shift yang akan datang. Buka Jadwal untuk melihatnya.',
                ],
            ],
        ],
        'document' => [
            'rejected' => [
                'title' => 'Dokumen ditolak',
                'body' => 'Berkas :type Anda ditolak oleh pemindai keamanan dan tidak disimpan. Unggah ulang berkas yang aman.',
            ],
        ],
        'approval' => [
            'task' => [
                'assigned' => [
                    'title' => 'Tugas persetujuan baru',
                    'body' => ':requester mengajukan :type. Tahap: :step. Buka tugas untuk meninjau.',
                ],
                'reminder' => [
                    'title' => 'Pengingat tugas persetujuan',
                    'body' => 'Pengajuan :type masih menunggu keputusan Anda.',
                ],
            ],
            'request' => [
                'approved' => [
                    'title' => 'Pengajuan disetujui',
                    'body' => ':type Anda telah disetujui.',
                ],
                'rejected' => [
                    'title' => 'Pengajuan ditolak',
                    'body' => ':type Anda ditolak. Lihat alasannya di detail pengajuan.',
                ],
                'returned' => [
                    'title' => 'Pengajuan dikembalikan',
                    'body' => ':type Anda dikembalikan untuk direvisi.',
                ],
                'cancelled' => [
                    'title' => 'Pengajuan dibatalkan',
                    'body' => ':type dibatalkan.',
                ],
            ],
            'delegation' => [
                'granted' => [
                    'title' => 'Delegasi persetujuan',
                    'body' => ':delegator mendelegasikan persetujuan kepada Anda.',
                ],
            ],
        ],
    ],
    'ui' => [
        'title' => 'Kotak masuk',
        'filter' => 'Filter notifikasi',
        'all' => 'Semua',
        'only_unread' => 'Belum dibaca',
        'mark_all' => 'Tandai semua dibaca',
        'mark_read' => 'Tandai dibaca',
        'open' => 'Buka',
        'unread' => 'Belum dibaca',
        'unread_count' => ':count belum dibaca',
        'all_read' => 'Semua notifikasi ditandai dibaca.',
        'empty_title' => 'Tidak ada notifikasi',
        'empty_body' => 'Notifikasi tugas dan status pengajuan Anda muncul di sini.',
        'empty_unread_title' => 'Semua sudah dibaca',
        'empty_unread_body' => 'Tidak ada notifikasi yang belum dibaca.',
        'approvals_link' => 'Buka persetujuan',
        'log_title' => 'Log pengiriman',
        'log_description' => 'Status pengiriman notifikasi ke kanal luar. Inbox tetap menjadi sumber status; kegagalan kirim tidak membatalkan transaksi.',
        'time' => 'Waktu',
        'event' => 'Event',
        'recipient' => 'Penerima',
        'channel' => 'Kanal',
        'status' => 'Status',
        'attempts' => 'Percobaan',
        'error' => 'Galat',
        'actions' => 'Aksi',
        'retry' => 'Ulangi',
        'retried' => 'Pengiriman diulang.',
        'email_pref' => 'Terima notifikasi juga lewat email',
        'email_pref_note' => 'Email hanya berisi pemberitahuan singkat dan tautan ke inbox.',
        'preferences' => 'Preferensi notifikasi',
        'save' => 'Simpan',
    ],
    'status' => [
        'queued' => 'Antre',
        'retry' => 'Mengulang',
        'delivered' => 'Terkirim',
        'failed' => 'Gagal',
        'dead_letter' => 'Dead letter',
    ],
    'errors' => [
        'not_retryable' => 'Pengiriman ini tidak dapat diulang pada statusnya sekarang.',
    ],
    'mail' => [
        'body' => 'Anda memiliki notifikasi baru di SMS HRIS. Buka inbox untuk melihat detailnya.',
        'action' => 'Buka inbox',
    ],
];

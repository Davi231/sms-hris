<?php

namespace App\Modules\Document;

use App\Modules\Config\Parameters;

/**
 * Kategori dokumen dan aturan berkasnya. Ekstensi yang diizinkan per kategori dan batas ukuran adalah PARAMETER CFG
 * (TODO-DEC-08); daftar `SAFE_EXTENSIONS` adalah batas keamanan teknis yang tidak dapat dilonggarkan lewat konfigurasi.
 */
class DocumentCategories
{
    /** Ekstensi yang boleh diaktifkan sama sekali, dengan MIME hasil deteksi isi yang sah. */
    public const SAFE_EXTENSIONS = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/octet-stream'],
    ];

    /** Ekstensi yang boleh dipratinjau inline; sisanya hanya diunduh. */
    public const PREVIEWABLE = ['pdf', 'jpg', 'jpeg', 'png'];

    /** @var array<string, list<string>> kategori => ekstensi bawaan (nilai sementara) */
    public const CATEGORIES = [
        'identity' => ['pdf', 'jpg', 'png'],
        'contract' => ['pdf', 'docx'],
        'certificate' => ['pdf', 'jpg', 'png'],
        'cv' => ['pdf', 'docx'],
        'agreement' => ['pdf', 'docx'],
        'other' => ['pdf', 'jpg', 'png'],
    ];

    public function __construct(private readonly Parameters $parameters) {}

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::CATEGORIES);
    }

    public static function has(string $category): bool
    {
        return isset(self::CATEGORIES[$category]);
    }

    /** @return list<string> */
    public function extensions(string $category): array
    {
        return $this->parameters->get("doc.extensions.{$category}");
    }

    public function maxBytes(): int
    {
        return (int) $this->parameters->get('doc.max_size_kb') * 1024;
    }

    /** Definisi parameter yang didaftarkan DOC ke CFG. */
    public static function parameterDefinitions(): array
    {
        $definitions = [
            'doc.max_size_kb' => ['value' => 5120, 'dec' => 'DEC-08', 'note' => 'Ukuran maksimum satu berkas (KB)', 'min' => 100, 'max' => 51200, 'critical' => false],
            'doc.link_ttl_seconds' => ['value' => 300, 'dec' => 'DEC-08', 'note' => 'Umur tautan akses berkas (detik)', 'min' => 30, 'max' => 3600, 'critical' => false],
            'doc.retention_months' => ['value' => null, 'dec' => 'DEC-08', 'note' => 'Retensi dokumen belum diputuskan: null = disimpan tanpa batas; tidak ada job penghapusan', 'type' => 'int_nullable', 'min' => 1, 'max' => 1200, 'critical' => true],
        ];

        foreach (self::CATEGORIES as $category => $extensions) {
            $definitions["doc.extensions.{$category}"] = [
                'value' => $extensions, 'dec' => 'DEC-08', 'note' => "Ekstensi yang diizinkan untuk kategori {$category}", 'type' => 'string_list',
                'allowed' => array_keys(self::SAFE_EXTENSIONS), 'critical' => true,
            ];
        }

        return $definitions;
    }
}

<?php

namespace App\Support\Scope;

/**
 * Objek yang bisa dicek scope-nya. Model/DTO modul menyatakan atribut scope-nya:
 *
 *   ['unit' => 3, 'region' => 1, 'project' => 5, 'site' => 9,   // nilai tunggal atau daftar ID
 *    'owner_user_id' => 12,                                      // pemilik (scope own)
 *    'subject_user_id' => 40,                                    // pekerja yang dinilai (scope subordinates)
 *    'resource' => ['vacancy' => 4, 'batch' => 7]]               // objek terdaftar
 *
 * Objek tanpa antarmuka ini hanya terjangkau scope company (default deny).
 */
interface ScopedResource
{
    /** @return array<string, mixed> */
    public function scopeAttributes(): array;
}

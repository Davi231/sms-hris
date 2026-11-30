<?php

namespace App\Support\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * Mengunci baris lewat primary key. Kunci yang dicari lewat indeks sekunder mengambil indeks itu dulu baru baris utama, sedangkan persetujuan
 * mengunci baris utama lalu mengubah kolom berindeks: urutan berlawanan, deadlock di MySQL.
 *
 * Panggil sesudah baris induk dikunci. Bila ada penulis yang tidak memakai kunci induk itu, periksa ulang syarat kueri pada hasilnya: baris
 * bisa berubah di antara pencarian ID dan penguncian.
 */
final class LockRows
{
    /** @return Collection<int, Model> baris yang cocok, dibaca ulang dengan kunci */
    public static function byKey(Builder $query): Collection
    {
        $model = $query->getModel();
        $ids = (clone $query)->reorder()->pluck($model->getQualifiedKeyName());

        return $model->newQuery()->whereKey($ids)->orderBy($model->getKeyName())->lockForUpdate()->get();
    }
}

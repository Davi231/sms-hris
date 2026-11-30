<?php

namespace App\Modules\Asset;

use App\Models\User;
use App\Modules\Site\Models\Site;
use App\Support\Scope\ScopeRefs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

class AssetRules
{
    public function __construct(private readonly ScopeRefs $refs) {}

    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('ast::ast.errors.'.$key, $replace)]);
    }

    /** Aset dalam jangkauan: seluruh perusahaan, atau menurut site/wilayah aset. Aset tanpa site hanya untuk scope perusahaan. */
    public function visible(Builder $query, User $user, string $permission = 'AST.view'): Builder
    {
        $refs = $this->refs->for($user, $permission);

        return $refs === null ? $query : $query->where(fn (Builder $q) => $q->whereIn('ast_assets.site_id', $refs['site'])
            ->orWhereIn('ast_assets.site_id', Site::query()->whereIn('region_id', $refs['region'])->select('id')));
    }
}

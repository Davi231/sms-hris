<?php

namespace App\Support\Scope;

use Carbon\CarbonInterface;

/** Satu penugasan aktif beserta kemampuan, field, dan scope-nya (satu unit evaluasi; tidak digabung dengan yang lain). */
final class ResolvedAssignment
{
    /**
     * @param  array<string, true>  $permissions  kunci MODUL.aksi
     * @param  array<string, string>  $fields  field => level (view|edit)
     * @param  list<array{type: ScopeType, resource_type: ?string, ref: ?int}>  $scopes
     */
    public function __construct(
        public readonly int $id,
        public readonly int $roleId,
        public readonly string $roleKey,
        public readonly string $roleName,
        public readonly int $versionId,
        public readonly int $version,
        public readonly bool $requiresMfa,
        public readonly array $permissions,
        public readonly array $fields,
        public readonly array $scopes,
        public readonly CarbonInterface $from,
        public readonly ?CarbonInterface $to,
    ) {}

    public function grants(string $permission): bool
    {
        return isset($this->permissions[$permission]);
    }

    public function fieldLevel(string $field): ?string
    {
        return $this->fields[$field] ?? null;
    }
}

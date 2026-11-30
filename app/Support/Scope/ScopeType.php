<?php

namespace App\Support\Scope;

/** Jenis scope pada penugasan (RBAC-002; PRD bagian L kolom "Scope / batas"). */
enum ScopeType: string
{
    case Company = 'company';
    case Unit = 'unit';
    case Region = 'region';
    case Project = 'project';
    case Site = 'site';
    case Subordinates = 'subordinates';
    case Own = 'own';
    /** Objek terdaftar: vacancy, batch payroll, kategori tiket, dst. (resource_type + scope_ref). */
    case Resource = 'resource';

    public function label(): string
    {
        return __('rbac::rbac.scope.'.$this->value);
    }

    /** Apakah scope ini butuh ID acuan. */
    public function needsReference(): bool
    {
        return in_array($this, [self::Unit, self::Region, self::Project, self::Site, self::Resource], true);
    }
}

<?php

namespace App\Support\Scope;

use App\Models\User;
use InvalidArgumentException;

/**
 * Aturan "grant tidak boleh melampaui kewenangan pemberi" (PRD L): scope yang diminta harus
 * tercakup oleh SATU penugasan milik pemberi yang memegang permission pengelola (mis. RBAC.assign).
 * Tidak ada penggabungan lintas penugasan.
 */
final class ScopeCoverage
{
    /**
     * @param  array{type: string|ScopeType, resource_type?: ?string, ref?: int|string|null}  $scope
     * @return array{type: ScopeType, resource_type: ?string, ref: ?int}
     */
    public static function normalize(array $scope): array
    {
        $type = $scope['type'] instanceof ScopeType ? $scope['type'] : ScopeType::tryFrom((string) ($scope['type'] ?? ''));

        if ($type === null) {
            throw new InvalidArgumentException('Jenis scope tidak dikenal.');
        }

        $ref = isset($scope['ref']) && $scope['ref'] !== '' ? (int) $scope['ref'] : null;
        $resource = $type === ScopeType::Resource ? ($scope['resource_type'] ?? null) : null;

        if ($type->needsReference() && $ref === null) {
            throw new InvalidArgumentException('Scope ini membutuhkan ID acuan.');
        }

        if ($type === ScopeType::Resource && ($resource === null || $resource === '')) {
            throw new InvalidArgumentException('Scope objek membutuhkan jenis objek.');
        }

        return ['type' => $type, 'resource_type' => $resource, 'ref' => $type->needsReference() ? $ref : null];
    }

    /** @param array{type: ScopeType, resource_type: ?string, ref: ?int} $grant */
    public static function covers(array $grant, array $requested): bool
    {
        if ($grant['type'] === ScopeType::Company) {
            return true;
        }

        return $grant['type'] === $requested['type']
            && $grant['resource_type'] === $requested['resource_type']
            && $grant['ref'] === $requested['ref'];
    }

    /** Setiap scope yang diminta tercakup oleh minimal satu scope pada penugasan pemberi yang sama. */
    public static function coversAll(array $grantScopes, array $requestedScopes): bool
    {
        foreach ($requestedScopes as $requested) {
            $covered = false;
            foreach ($grantScopes as $grant) {
                if (self::covers($grant, $requested)) {
                    $covered = true;
                    break;
                }
            }
            if (! $covered) {
                return false;
            }
        }

        return $requestedScopes !== [];
    }

    /** Penugasan pemberi yang memegang $permission DAN mencakup semua scope yang diminta (atau null). */
    public static function findGrant(AccessEvaluator $evaluator, User $actor, string $permission, array $requestedScopes): ?ResolvedAssignment
    {
        foreach ($evaluator->grantsFor($actor, $permission) as $grant) {
            if (self::coversAll($grant->scopes, $requestedScopes)) {
                return $grant;
            }
        }

        return null;
    }
}

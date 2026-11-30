<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Client\Actions\ActivateClient;
use App\Modules\Client\Actions\SaveClient;
use App\Modules\Client\Actions\SaveClientContact;
use App\Modules\Client\ClientIntegrations;
use App\Modules\Client\Models\Client;
use App\Modules\Rbac\PermissionCatalog;

/** Pembantu test CLI: pengguna dengan izin, klien aktif, dan penyedia proyek tiruan (PRO belum ada). */
final class ClientFixtures
{
    public static function boot(): void
    {
        app(PermissionCatalog::class)->sync();
        ApprovalFixtures::workflow([[1, 'Persetujuan Operations Manager', 'CLI.review']], 'cli.closure');
    }

    public static function ops(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['CLI.view', 'CLI.manage'], $scopes);
    }

    public static function reviewer(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['CLI.view', 'CLI.review'], $scopes);
    }

    public static function draft(?User $actor = null, array $data = []): Client
    {
        return app(SaveClient::class)->handle($actor ?? self::ops(), null, $data + ['code' => 'C'.random_int(1000, 99999), 'name' => 'PT Contoh Klien', 'address' => 'Jl. Sudirman 1'], 'c-'.uniqid());
    }

    public static function pic(User $actor, Client $client, array $data = [])
    {
        return app(SaveClientContact::class)->handle($actor, $client, null, $data + ['name' => 'Rina PIC', 'phone' => '021-5550000', 'email' => 'pic@klien.test', 'is_primary' => true], 'k-'.uniqid());
    }

    public static function active(?User $actor = null, array $data = []): Client
    {
        $actor ??= self::ops();
        $client = self::draft($actor, $data);
        self::pic($actor, $client);

        return app(ActivateClient::class)->handle($actor, $client, null, 'a-'.uniqid());
    }

    /** Mendaftarkan penyedia proyek aktif tiruan: [clientId => [['id' => 1, 'name' => 'Proyek A'], ...]]. */
    public static function projects(array $byClient): void
    {
        app(ClientIntegrations::class)->registerProjects(fn (int $clientId) => $byClient[$clientId] ?? []);
    }
}

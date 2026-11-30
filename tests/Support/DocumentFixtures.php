<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Rbac\PermissionCatalog;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

/** Pembantu test DOC: disk palsu, pengguna dengan permission+scope, dan berkas uji (bersih, berbahaya, palsu). */
final class DocumentFixtures
{
    public static function boot(): void
    {
        Storage::fake('documents');
        app(PermissionCatalog::class)->sync();
    }

    /** @param list<array> $scopes */
    public static function user(array $permissions, array $scopes = [['company']]): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('doc-'.$user->id, array_merge(['PORTAL.management'], $permissions)), $scopes);

        return $user;
    }

    public static function pdf(string $name = 'ktp.pdf', string $extra = ''): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nendobj\n{$extra}\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n");
    }

    public static function png(string $name = 'foto.png'): UploadedFile
    {
        return UploadedFile::fake()->image($name, 20, 20);
    }

    /** @param array<string, string> $entries */
    public static function docx(string $name = 'cv.docx', array $entries = []): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'dx');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries + ['[Content_Types].xml' => '<Types/>', 'word/document.xml' => '<w:document/>'] as $entry => $content) {
            $zip->addFromString($entry, $content);
        }
        $zip->close();
        $bytes = file_get_contents($path);
        unlink($path);

        return UploadedFile::fake()->createWithContent($name, $bytes);
    }
}

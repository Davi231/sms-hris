<?php

namespace App\Modules\Document;

use App\Models\User;
use App\Modules\Config\Parameters;
use App\Modules\Document\Models\DocumentVersion;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;

/**
 * Satu tempat untuk izin akses berkas (dipakai saat menerbitkan tautan DAN saat tautan dipakai):
 * permission (DOC.view untuk pratinjau, DOC.download untuk unduh) -> scope dokumen -> status versi. Tidak ada tautan publik:
 * tautan bertanda tangan terikat ke pengguna dan tetap diperiksa ulang saat dipakai.
 */
class DocumentAccess
{
    public const MODES = ['download', 'preview'];

    public function __construct(private readonly Parameters $parameters) {}

    public static function permission(string $mode): string
    {
        return $mode === 'preview' ? 'DOC.view' : 'DOC.download';
    }

    /**
     * @throws AuthorizationException 403 tanpa izin, 404 di luar scope
     */
    public function authorize(User $user, DocumentVersion $version, string $mode): void
    {
        Gate::forUser($user)->authorize(self::permission($mode), $version->document);

        abort_unless($version->isDownloadable(), 404);
        abort_if($mode === 'preview' && ! in_array($version->extension, DocumentCategories::PREVIEWABLE, true), 422, __('doc::doc.errors.no_preview'));
    }

    public function signedUrl(User $user, DocumentVersion $version, string $mode): string
    {
        return URL::temporarySignedRoute('documents.file', now()->addSeconds((int) $this->parameters->get('doc.link_ttl_seconds')), [
            'version' => $version->public_id, 'mode' => $mode, 'u' => $user->getKey(),
        ]);
    }
}

<?php

namespace App\Modules\Career\Actions;

use App\Models\User;
use App\Modules\Career\CareerAccess;
use App\Modules\Career\Models\Application;
use App\Modules\Config\Parameters;
use App\Modules\Document\Scanning\MalwareScanner;
use App\Modules\Document\UploadValidator;
use App\Modules\Notification\Notifier;
use App\Modules\Recruitment\Models\Vacancy;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * CAR-003: kirim lamaran dengan CV. Lowongan dikunci lalu diperiksa masih terbuka (EX-CAR: terlambat ditolak, profil tetap tersimpan);
 * satu lamaran aktif per pelamar per lowongan; nomor referensi unik.
 */
class SubmitApplication
{
    use Idempotent;

    public function __construct(
        private readonly CareerAccess $access, private readonly UploadValidator $validator, private readonly MalwareScanner $scanner, private readonly Parameters $parameters,
        private readonly Notifier $notifier, private readonly AuditLogger $audit,
    ) {}

    /** @param array{cover_note?: mixed, cv?: ?UploadedFile} $data */
    public function handle(User $actor, Vacancy $vacancy, array $data, string $idempotencyKey): ?Application
    {
        $this->access->authorizeOwn($actor);

        $result = null;
        $stored = null;

        try {
            $this->once('car.apply.'.$idempotencyKey, function () use ($actor, $vacancy, $data, &$result, &$stored) {
                $open = Vacancy::query()->lockForUpdate()->findOrFail($vacancy->id);

                if (! $open->isOpen()) {
                    CareerAccess::fail('vacancy', 'closed');
                }

                $profile = $this->access->readyProfile($actor) ?? CareerAccess::fail('vacancy', 'profile');

                if (Application::query()->where('vacancy_id', $open->id)->where('user_id', $actor->getKey())->where('status', '!=', 'withdrawn')->exists()) {
                    CareerAccess::fail('vacancy', 'duplicate');
                }

                $stored = $this->storeCv($data['cv'] ?? null);
                $note = trim((string) ($data['cover_note'] ?? ''));

                do {
                    $reference = 'APP-'.now()->format('ym').'-'.Str::upper(Str::random(6));
                } while (Application::query()->where('reference', $reference)->exists());

                try {
                    $application = Application::create($stored + [
                        'vacancy_id' => $open->id, 'user_id' => $actor->getKey(), 'reference' => $reference, 'status' => 'submitted', 'cover_note' => $note === '' ? null : mb_substr($note, 0, 2000),
                        'snapshot' => ['name' => $actor->name, 'email' => $actor->email, 'phone' => $profile->phone, 'city' => $profile->city, 'last_education' => $profile->last_education, 'experience' => $profile->experience],
                        'consent_version' => $profile->consent_version, 'submitted_at' => now(),
                    ]);
                } catch (UniqueConstraintViolationException) {
                    CareerAccess::fail('vacancy', 'duplicate');
                }

                $this->audit->record('career.application.submitted', actor: $actor, object: $application, metadata: ['vacancy' => $open->id, 'reference' => $reference]);
                $this->notifier->notify('car.application.received', [$actor->getKey()], [], ['route' => 'car.applications'], 'car.received.'.$application->id);

                $result = $application->fresh();
            });
        } catch (Throwable $e) {
            if (isset($stored['cv_path'])) {
                Storage::disk('career')->delete($stored['cv_path']); // berkas tidak tersisa bila transaksi batal
            }

            throw $e;
        }

        return $result;
    }

    /** NFR-03: ukuran, ekstensi, MIME isi, dan pemindaian. @return array{cv_path: string, cv_mime: string, cv_sha256: string, cv_name: string} */
    private function storeCv(?UploadedFile $file): array
    {
        if ($file === null) {
            CareerAccess::fail('cv', 'cv_required');
        }

        $max = (int) $this->parameters->get('car.cv_max_kb'); // TODO-DEC-05

        if ($file->isValid() && $file->getSize() > $max * 1024) {
            CareerAccess::fail('cv', 'cv_too_large', ['max' => (int) ceil($max / 1024)]);
        }

        try {
            $checked = $this->validator->validate($file, 'cv');
        } catch (ValidationException $e) {
            throw ValidationException::withMessages(['cv' => collect($e->errors())->flatten()->all()]);
        }

        if (! $this->scanner->scan($file->getRealPath(), $checked['extension'])->isClean()) {
            CareerAccess::fail('cv', 'cv_unsafe');
        }

        $path = 'cv/'.now()->format('Y/m').'/'.Str::ulid().'.'.$checked['extension'];
        Storage::disk('career')->put($path, (string) file_get_contents($file->getRealPath()));

        return ['cv_path' => $path, 'cv_mime' => $checked['mime'], 'cv_sha256' => $checked['sha256'], 'cv_name' => $checked['name']];
    }
}

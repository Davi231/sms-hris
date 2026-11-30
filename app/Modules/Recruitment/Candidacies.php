<?php

namespace App\Modules\Recruitment;

use App\Models\User;
use App\Modules\Career\Models\Application;
use App\Modules\Recruitment\Models\Candidacy;
use App\Modules\Recruitment\Models\Stage;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Proses seleksi: urutan kunci lowongan (induk) -> lamaran -> proses. Lamaran yang ditarik pelamar tidak diproses. */
class Candidacies
{
    public function find(Application $application): ?Candidacy
    {
        return Candidacy::query()->where('application_id', $application->id)->first();
    }

    /** Dibuat saat tindakan pertama. $running = false mengizinkan proses yang sudah punya hasil. */
    public function lock(Application $application, bool $running = true): Candidacy
    {
        Vacancy::query()->lockForUpdate()->findOrFail($application->vacancy_id);
        $locked = Application::query()->lockForUpdate()->findOrFail($application->id);

        if ($locked->getAttribute('status') === 'withdrawn') {
            self::fail('candidate', 'withdrawn');
        }

        $candidacy = Candidacy::query()->where('application_id', $locked->id)->lockForUpdate()->first()
            ?? Candidacy::create(['application_id' => $locked->id, 'vacancy_id' => $locked->vacancy_id]);

        if ($running && $candidacy->outcome !== null) {
            self::fail('candidate', 'finished');
        }

        return $candidacy;
    }

    /** Tahap lowongan: milik jenis layanannya, atau tahap bawaan. @return Collection<int, Stage> */
    public function stages(Vacancy $vacancy): Collection
    {
        $own = Stage::query()->where('service_type_id', $vacancy->project->service_type_id)->where('is_active', true)->orderBy('position')->get();

        return $own->isNotEmpty() ? $own : Stage::query()->whereNull('service_type_id')->where('is_active', true)->orderBy('position')->get();
    }

    public function record(Candidacy $candidacy, User $actor, string $type, ?string $detail = null, ?string $note = null): void
    {
        $candidacy->events()->create(['type' => $type, 'detail' => $detail, 'note' => $note === null ? null : mb_substr($note, 0, 500), 'actor_id' => $actor->getKey()]);
    }

    public static function text(mixed $value, string $field, int $max = 500): string
    {
        $text = trim((string) (is_scalar($value) ? $value : ''));

        if ($text === '' || mb_strlen($text) > $max) {
            self::fail($field, 'required', ['max' => $max]);
        }

        return $text;
    }

    /** @param array<string, mixed> $replace */
    public static function fail(string $field, string $key, array $replace = []): never
    {
        throw ValidationException::withMessages([$field => __('ats::ats.errors.'.$key, $replace)]);
    }
}

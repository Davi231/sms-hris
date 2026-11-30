<?php

namespace App\Modules\Training\Actions;

use App\Models\User;
use App\Modules\Organization\Models\OrgPosition;
use App\Modules\Training\Models\Course;
use App\Modules\Training\TrainingRules;
use App\Support\Audit\AuditLogger;
use App\Support\Concerns\Idempotent;
use App\Support\Concurrency\RecordVersion;
use App\Support\Scope\SimulatedResource;
use Illuminate\Support\Facades\Gate;

/** TRN-001: master pelatihan (topik, penyelenggara, masa berlaku, jabatan yang mewajibkan). */
class SaveCourse
{
    use Idempotent;

    public function __construct(private readonly AuditLogger $audit) {}

    /** @param array<string, mixed> $data */
    public function handle(User $actor, array $data, string $idempotencyKey, ?Course $course = null, ?string $version = null): ?Course
    {
        Gate::forUser($actor)->authorize('TRN.manage', new SimulatedResource([]));
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        $name = trim((string) ($data['name'] ?? ''));
        $provider = trim((string) ($data['provider'] ?? ''));
        $months = trim((string) ($data['valid_months'] ?? ''));
        $position = (int) ($data['position_id'] ?? 0) ?: null;
        $status = (string) ($data['status'] ?? 'active');

        if ($course === null && ! preg_match('/^[A-Z0-9_-]{2,30}$/', $code)) {
            TrainingRules::fail('code', 'code');
        }

        if ($name === '' || $provider === '' || mb_strlen($name) > 150 || mb_strlen($provider) > 150 || ! in_array($status, ['active', 'inactive'], true)) {
            TrainingRules::fail('name', 'name');
        }

        if ($months !== '' && (! ctype_digit($months) || (int) $months < 1 || (int) $months > 600)) {
            TrainingRules::fail('valid_months', 'months');
        }

        if ($position && ! OrgPosition::query()->whereKey($position)->exists()) {
            TrainingRules::fail('position_id', 'position');
        }

        $result = null;

        $this->once('trn.course.'.$actor->getKey().'.'.$idempotencyKey, function () use ($actor, $course, $version, $code, $name, $provider, $months, $position, $status, &$result) {
            $values = ['name' => $name, 'provider' => $provider, 'valid_months' => $months === '' ? null : (int) $months, 'position_id' => $position, 'status' => $status];

            if ($course === null) {
                if (Course::query()->where('code', $code)->exists()) {
                    TrainingRules::fail('code', 'code_taken');
                }

                $result = Course::create($values + ['code' => $code]);
            } else {
                $row = Course::query()->lockForUpdate()->findOrFail($course->id);
                RecordVersion::assert((string) $version, $row);
                $row->update($values);
                $result = $row;
            }

            $this->audit->record('training.course.saved', actor: $actor, object: $result, metadata: ['code' => $result->code]);
        });

        return $result;
    }
}

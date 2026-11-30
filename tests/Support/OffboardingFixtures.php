<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Approval\Models\ApprovalRequest;
use App\Modules\Asset\Models\Asset;
use App\Modules\Employee\Models\Employee;
use App\Modules\Offboarding\Actions\SubmitOffboarding;
use App\Modules\Offboarding\Database\Seeders\OffboardingSeeder;
use App\Modules\Offboarding\Models\OffboardingCase;
use App\Support\Approval\ApprovalEngine;
use Illuminate\Support\Str;

final class OffboardingFixtures
{
    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new OffboardingSeeder)->run();
    }

    public static function hr(array $scopes = [['company']]): User
    {
        return OrgFixtures::user(['OFF.view', 'OFF.create', 'OFF.update', 'OFF.submit'], $scopes)->fresh();
    }

    public static function manager(): User
    {
        return OrgFixtures::user(['OFF.view', 'OFF.review', 'OFF.approve'])->fresh();
    }

    public static function payroll(): User
    {
        return OrgFixtures::user(['OFF.view', 'OFF.settle'])->fresh();
    }

    public static function submit(User $actor, Employee $employee, string $date): OffboardingCase
    {
        return app(SubmitOffboarding::class)->handle($actor, ['employee_number' => $employee->employee_number, 'type' => 'resign', 'effective_date' => $date, 'reason' => 'Contoh'], (string) Str::uuid());
    }

    public static function approve(OffboardingCase $case, ?User $actor = null): OffboardingCase
    {
        $approval = ApprovalRequest::query()->where('subject_type', OffboardingCase::class)->where('subject_id', $case->id)->where('status', 'in_review')->latest('id')->firstOrFail();
        app(ApprovalEngine::class)->decide($approval, $actor ?? self::manager(), 'approve', null, 'od-'.uniqid());

        return $case->fresh();
    }

    public static function asset(): Asset
    {
        return Asset::create(['code' => 'OFF-'.Str::upper(Str::random(5)), 'name' => 'Seragam satu', 'type' => 'Seragam', 'kind' => 'unit', 'created_by' => 1]);
    }
}

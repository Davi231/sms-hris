<?php

use App\Modules\Employee\EmployeeEmploymentReader;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Training\Actions\AssignParticipants;
use App\Modules\Training\Actions\IssueCertificate;
use App\Modules\Training\Actions\RecordCompletion;
use App\Modules\Training\Actions\SaveCourse;
use App\Modules\Training\Actions\ScheduleSession;
use App\Modules\Training\Models\Certificate;
use App\Modules\Training\TrainingReadiness;
use App\Modules\Training\TrainingReminders;
use App\Support\Time\BusinessDate;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\Support\AttendanceFixtures as A;
use Tests\Support\OrgFixtures;
use Tests\Support\Rbac;

beforeEach(function () {
    Carbon::setTestNow('2026-11-10 02:00:00');
    A::boot();
    Storage::fake('training');
    $this->w = A::worker();
    $this->hr = OrgFixtures::user(['TRN.view', 'TRN.manage', 'TRN.download'])->fresh();
    $this->key = fn () => (string) Str::uuid();
    $this->course = app(SaveCourse::class)->handle($this->hr, ['code' => 'SEC-01', 'name' => 'Satpam dasar', 'provider' => 'Contoh', 'valid_months' => '12', 'position_id' => app(EmployeeEmploymentReader::class)->on($this->w['employee'], BusinessDate::now())->position_id], ($this->key)());
    $this->file = fn () => UploadedFile::fake()->createWithContent('sertifikat.pdf', "%PDF-1.4\n%%EOF");
});

afterEach(fn () => Carbon::setTestNow());

it('assigns, records the result, and keeps old certificates on renewal (UAT-TRN)', function () {
    $session = app(ScheduleSession::class)->handle($this->hr, ['course_id' => $this->course->id, 'starts_on' => '2026-11-01', 'ends_on' => '2026-11-03'], ($this->key)());
    $number = $this->w['employee']->employee_number;
    expect(app(AssignParticipants::class)->handle($this->hr, $session, $number, ($this->key)()))->toBe(1)->and(app(AssignParticipants::class)->handle($this->hr, $session, $number, ($this->key)()))->toBe(0);
    $participant = $session->participants()->sole();
    app(RecordCompletion::class)->handle($this->hr, $participant, ['status' => 'completed', 'completed_on' => '2026-11-03', 'score' => '90'], ($this->key)());
    expect(fn () => app(RecordCompletion::class)->handle($this->hr, $participant->fresh(), ['status' => 'failed', 'completed_on' => '2026-11-03'], ($this->key)()))->toThrow(ValidationException::class);

    $issue = fn (string $no, string $on) => app(IssueCertificate::class)->handle($this->hr, ['employee_number' => $number, 'course_id' => $this->course->id, 'number' => $no, 'issued_on' => $on, 'file' => ($this->file)()], ($this->key)());
    $first = $issue('C-1', '2025-12-01');
    expect($first->expires_on->toDateString())->toBe('2026-12-01')->and($first->validity(30))->toBe('expiring')->and(app(TrainingReminders::class)->run())->toBe(1)
        ->and(InboxMessage::query()->where('event_key', 'trn.certificate.expiring')->count())->toBeGreaterThan(0);
    $second = $issue('C-2', '2026-11-05');

    expect(Certificate::count())->toBe(2)->and($second->previous_id)->toBe($first->id)->and(Certificate::query()->current()->sole()->id)->toBe($second->id)
        ->and(app(TrainingReadiness::class)->lines(collect([$this->w['employee']]))->sole()['state'])->toBe('valid');
});

it('serves the management pages and my own certificates', function () {
    expect(app(TrainingReadiness::class)->lines(collect([$this->w['employee']]))->sole()['state'])->toBe('missing');
    $number = $this->w['employee']->employee_number;
    $this->actingAs($this->hr)->post('/training/sessions', ['course_id' => $this->course->id, 'starts_on' => '2026-11-20', 'ends_on' => '2026-11-21', 'key' => 'h1'])->assertRedirect('/training');
    $this->post('/training/sessions/1/participants', ['employee_numbers' => $number, 'key' => 'h2'])->assertRedirect();
    $this->post('/training/certificates', ['employee_number' => $number, 'course_id' => $this->course->id, 'number' => 'C-9', 'issued_on' => '2026-11-01', 'file' => ($this->file)(), 'key' => 'h3'])->assertRedirect();

    foreach (['/training', '/training/sessions/1', '/training/certificates', '/training/readiness', '/training/courses'] as $url) {
        $this->get($url)->assertOk();
    }

    $this->get('/training/certificates/1/download')->assertOk();
    Rbac::grant($this->w['user'], Rbac::role('trn-me', ['TRN.view']), [['own']]);
    $this->actingAs($this->w['user']->fresh())->get('/employee/training')->assertOk()->assertSee('Satpam dasar')->assertSee('C-9');
    $this->get('/employee/training/certificates/1')->assertOk();
});

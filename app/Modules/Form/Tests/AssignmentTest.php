<?php

use App\Modules\Form\Actions\EndFormAssignment;
use App\Modules\Form\Actions\RetireFormTemplate;
use App\Modules\Form\FormResolver;
use App\Modules\Form\Models\FormAssignment;
use App\Support\Audit\AuditLog;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Tests\Support\AssignmentFixtures as P;
use Tests\Support\FormFixtures as F;
use Tests\Support\ShiftFixtures as S;

/*
| FRM-003: template berlaku per layanan, proyek, atau individu, bertanggal efektif. Tingkat paling khusus menang (individu, lalu proyek, lalu
| layanan) dan semua template pada tingkat itu berlaku (keputusan pemilik proyek 2026-11-29, TODO-DEC-03).
*/

beforeEach(function () {
    Carbon::setTestNow('2026-11-02 00:30:00');
    F::boot();
    $this->slot = P::slot();
    $this->employee = P::employee();
    P::place($this->employee, $this->slot);
    $this->service = $this->slot['project']->service_type_id;
});

afterEach(fn () => Carbon::setTestNow());

/** @return array<string, mixed> */
function asgErrors(Closure $call): array
{
    try {
        $call();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return [];
}

/** @return list<string> kode template yang berlaku */
function formsFor($employee, int $day = 0): array
{
    return app(FormResolver::class)->for($employee->fresh(), S::day($day))->map(fn (array $row) => $row['template']->code.':'.$row['level'].':v'.$row['version']->version)->sort()->values()->all();
}

it('assigns only published templates to active targets, from today on, without overlap', function () {
    $template = F::published();
    $draftOnly = F::template();
    F::field($draftOnly);

    expect(asgErrors(fn () => F::assign($draftOnly, 'service', $this->service)))->toHaveKey('template')
        ->and(asgErrors(fn () => F::assign($template, 'service', 999999)))->toHaveKey('target_id')
        ->and(asgErrors(fn () => F::assign($template, 'unit', 1)))->toHaveKey('target_type')
        ->and(asgErrors(fn () => F::assign($template, 'service', $this->service, ['starts_on' => S::day(-1)])))->toHaveKey('starts_on')
        ->and(asgErrors(fn () => F::assign($template, 'service', $this->service, ['ends_on' => S::day(-1)])))->toHaveKey('ends_on');

    $row = F::assign($template, 'service', $this->service, ['ends_on' => S::day(10)]);
    expect($row->service_type_id)->toBe($this->service)->and(asgErrors(fn () => F::assign($template, 'service', $this->service, ['starts_on' => S::day(10)])))->toHaveKey('starts_on');
    F::assign($template, 'service', $this->service, ['starts_on' => S::day(11)]); // sesudah periode pertama
    F::assign($template, 'project', $this->slot['project']->id);                  // sasaran lain
    expect(FormAssignment::count())->toBe(3)->and(AuditLog::where('action', 'form.assignment.created')->count())->toBe(3);
});

it('lets the most specific level win, with every template on that level', function () {
    $generic = F::published(data: ['code' => 'UMUM']);
    F::assign($generic, 'service', $this->service);
    expect(formsFor($this->employee))->toBe(['UMUM:service:v1']);

    F::assign(F::published(data: ['code' => 'PRJ-A']), 'project', $this->slot['project']->id);
    F::assign(F::published(data: ['code' => 'PRJ-B']), 'project', $this->slot['project']->id, ['starts_on' => S::day(2)]);
    expect(formsFor($this->employee))->toBe(['PRJ-A:project:v1'])->and(formsFor($this->employee, 2))->toBe(['PRJ-A:project:v1', 'PRJ-B:project:v1']);

    F::assign(F::published(data: ['code' => 'SAYA']), 'employee', $this->employee->id, ['ends_on' => S::day(3)]);
    expect(formsFor($this->employee, 3))->toBe(['SAYA:employee:v1'])->and(formsFor($this->employee, 4))->toBe(['PRJ-A:project:v1', 'PRJ-B:project:v1']);
});

it('follows placements and version dates, and gives nothing without a match', function () {
    $template = F::published(data: ['code' => 'UMUM']);
    F::assign($template, 'service', $this->service);
    F::newDraft($template);
    F::publish($template, S::day(5));
    $unplaced = P::employee();
    F::assign(F::published(data: ['code' => 'LEPAS']), 'employee', $unplaced->id);

    expect(formsFor($this->employee, 4))->toBe(['UMUM:service:v1'])->and(formsFor($this->employee, 5))->toBe(['UMUM:service:v2'])
        ->and(formsFor($this->employee, 200))->toBe([])           // sesudah penempatan berakhir
        ->and(formsFor($unplaced))->toBe(['LEPAS:employee:v1'])->and(formsFor(P::employee()))->toBe([]);
});

it('falls back when the more specific template has no version yet or is retired', function () {
    $generic = F::published(data: ['code' => 'UMUM']);
    F::assign($generic, 'service', $this->service);
    $later = F::template(['code' => 'NANTI']);
    F::field($later);
    F::publish($later, S::day(7));
    F::assign($later, 'project', $this->slot['project']->id);
    expect(formsFor($this->employee))->toBe(['UMUM:service:v1'])->and(formsFor($this->employee, 7))->toBe(['NANTI:project:v1']);

    app(RetireFormTemplate::class)->handle(F::publisher(), $later->fresh(), 'Batal', 'rt-1');
    expect(formsFor($this->employee, 7))->toBe(['UMUM:service:v1']);
});

it('ends a running assignment from today on and cancels one that has not started', function () {
    $template = F::published();
    $running = F::assign($template, 'service', $this->service);
    $future = F::assign($template, 'project', $this->slot['project']->id, ['starts_on' => S::day(5)]);
    $actor = F::admin();
    $end = fn (FormAssignment $a, ?string $date, string $reason = 'Selesai') => app(EndFormAssignment::class)->handle($actor, $a->fresh(), ['ends_on' => $date, 'reason' => $reason], 'en-'.uniqid());

    expect(asgErrors(fn () => $end($running, S::day(-1))))->toHaveKey('ends_on')->and(asgErrors(fn () => $end($running, null)))->toHaveKey('ends_on')->and(asgErrors(fn () => $end($running, S::day(3), '')))->toHaveKey('reason');
    $end($running, S::day(3));
    expect($running->fresh()->ends_on->toDateString())->toBe(S::day(3))->and($running->fresh()->status)->toBe('active')->and(asgErrors(fn () => $end($running, S::day(8))))->toHaveKey('ends_on');
    $end($future, null);
    expect($future->fresh()->status)->toBe('cancelled')->and(asgErrors(fn () => $end($future, null)))->toHaveKey('assignment');
});

it('limits project and individual assignments to the actors scope, and service-wide ones to the company', function () {
    $template = F::published();
    $other = P::slot();
    $stranger = P::employee();
    P::place($stranger, $other);
    $scoped = F::admin([['project', $this->slot['project']->id]]);

    expect(F::assign($template, 'project', $this->slot['project']->id, [], $scoped))->not->toBeNull()->and(F::assign($template, 'employee', $this->employee->id, [], $scoped))->not->toBeNull()
        ->and(fn () => F::assign($template, 'project', $other['project']->id, [], $scoped))->toThrow(AuthorizationException::class)
        ->and(fn () => F::assign($template, 'employee', $stranger->id, [], $scoped))->toThrow(AuthorizationException::class)
        ->and(fn () => F::assign($template, 'service', $this->service, [], $scoped))->toThrow(AuthorizationException::class)
        ->and(fn () => F::assign($template, 'project', $this->slot['project']->id, [], F::viewer()))->toThrow(AuthorizationException::class)
        ->and(FormAssignment::count())->toBe(2);
});

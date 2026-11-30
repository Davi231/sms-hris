<?php

namespace Database\Seeders\Demo;

use App\Models\User;
use App\Modules\ClientPortal\Actions\RespondFeedback;
use App\Modules\ClientPortal\Actions\SubmitFeedback;
use App\Modules\Helpdesk\Actions\CreateTicket;
use App\Modules\Helpdesk\Actions\ProgressTicket;
use App\Modules\Helpdesk\Actions\ReplyTicket;
use App\Modules\Helpdesk\Models\TicketCategory;
use App\Modules\Offboarding\Actions\SubmitOffboarding;
use App\Modules\Reimbursement\Actions\ProgressClaim;
use App\Modules\Reimbursement\Actions\SubmitClaim;
use App\Modules\Reimbursement\Models\ClaimCategory;
use App\Modules\Training\Actions\AssignParticipants;
use App\Modules\Training\Actions\IssueCertificate;
use App\Modules\Training\Actions\RecordCompletion;
use App\Modules\Training\Actions\ScheduleSession;
use App\Modules\Training\Models\Course;

/** Reimbursement, helpdesk, pelatihan, masukan klien, dan offboarding: sebagian selesai, sebagian menunggu. */
final class DemoServices
{
    public function __construct(private readonly DemoContext $demo) {}

    public function run(): void
    {
        $this->training();
        $this->reimbursement();
        $this->helpdesk();
        $this->feedback();
        $this->demo->now();
        app(SubmitOffboarding::class)->handle($this->demo->maker, ['employee_number' => $this->demo->employees['karyawan7']->employee_number, 'type' => 'resign',
            'effective_date' => $this->demo->day(20), 'reason' => 'Pindah domisili (demo)'], $this->demo->key());
    }

    private function training(): void
    {
        $maker = $this->demo->maker;
        $course = Course::query()->where('code', 'DEMO-TRN')->sole();
        $numbers = $this->demo->employees['karyawan']->employee_number."\n".$this->demo->employees['karyawan2']->employee_number;

        $this->demo->at($this->demo->day(-20));
        $past = app(ScheduleSession::class)->handle($maker, ['course_id' => $course->id, 'starts_on' => $this->demo->day(-20), 'ends_on' => $this->demo->day(-18)], $this->demo->key());
        app(AssignParticipants::class)->handle($maker, $past, $numbers, $this->demo->key());
        $this->demo->at($this->demo->day(-17));
        $participant = $past->participants()->where('employee_id', $this->demo->employees['karyawan']->id)->sole();
        app(RecordCompletion::class)->handle($maker, $participant, ['status' => 'completed', 'completed_on' => $this->demo->day(-18), 'score' => '88'], $this->demo->key());
        app(IssueCertificate::class)->handle($maker, ['employee_number' => $this->demo->employees['karyawan']->employee_number, 'course_id' => $course->id, 'number' => 'DEMO-CERT-001',
            'issued_on' => $this->demo->day(-18), 'file' => $this->demo->pdf('sertifikat')], $this->demo->key());

        $this->demo->now();
        $next = app(ScheduleSession::class)->handle($maker, ['course_id' => $course->id, 'starts_on' => $this->demo->day(5), 'ends_on' => $this->demo->day(6)], $this->demo->key());
        app(AssignParticipants::class)->handle($maker, $next, $numbers, $this->demo->key());
    }

    private function reimbursement(): void
    {
        $this->demo->at($this->demo->day(-6));
        $paid = $this->claim('karyawan', 'TRANSPORT', 75000, $this->demo->day(-7), 'Transport ke lokasi pelatihan (demo)');
        $this->demo->approve($paid);
        app(ProgressClaim::class)->handle($this->demo->payer, $paid->fresh(), 'finance', [], $this->demo->key());
        app(ProgressClaim::class)->handle($this->demo->payer, $paid->fresh(), 'paid', ['reference' => 'DEMO-REIMB-1'], $this->demo->key());

        $this->demo->now();
        $this->claim('karyawan2', 'MEAL', 40000, $this->demo->day(-1), 'Makan saat lembur (demo)');
    }

    private function claim(string $username, string $category, int $amount, string $date, string $note): mixed
    {
        return app(SubmitClaim::class)->handle($this->demo->users[$username], ['category_id' => ClaimCategory::query()->where('code', $category)->sole()->id, 'expense_date' => $date,
            'amount' => (string) $amount, 'description' => $note, 'evidence' => $this->demo->pdf('struk '.$category)], $this->demo->key());
    }

    private function helpdesk(): void
    {
        $this->demo->at($this->demo->day(-4));
        $solved = $this->ticket('karyawan', 'PAYROLL', 'Pertanyaan slip gaji', 'Bagaimana membaca potongan pada slip? (demo)');
        app(ReplyTicket::class)->handle($this->demo->checker, $solved->fresh(), ['message' => 'Rincian potongan ada di bagian bawah slip. (demo)'], $this->demo->key());
        app(ProgressTicket::class)->handle($this->demo->checker, $solved->fresh(), 'resolve', 'Sudah dijelaskan (demo)', $this->demo->key());

        $this->demo->at($this->demo->day(-1));
        $this->ticket('karyawan', 'EQUIPMENT', 'Seragam sobek', 'Mohon penggantian satu seragam. (demo)');

        $this->demo->now();
        $this->ticket('karyawan2', 'ATTENDANCE', 'Jadwal minggu depan', 'Apakah jadwal minggu depan berubah? (demo)');
    }

    private function ticket(string $username, string $category, string $subject, string $message): mixed
    {
        return app(CreateTicket::class)->handle($this->demo->users[$username], ['category_id' => TicketCategory::query()->where('code', $category)->sole()->id, 'subject' => $subject, 'message' => $message], $this->demo->key());
    }

    private function feedback(): void
    {
        /** @var User $client */
        $client = $this->demo->users['klien'];
        $base = ['project_id' => $this->demo->project->id, 'site_id' => $this->demo->site->id];

        $this->demo->at($this->demo->day(-3));
        $first = app(SubmitFeedback::class)->handle($client, $base + ['rating' => '4', 'message' => 'Petugas sigap dan ramah. (demo)'], $this->demo->key());
        app(RespondFeedback::class)->handle($this->demo->checker, $first, 'Terima kasih atas masukannya. (demo)', $this->demo->key());

        $this->demo->now();
        app(SubmitFeedback::class)->handle($client, $base + ['rating' => '3', 'message' => 'Mohon patroli malam diperbanyak. (demo)'], $this->demo->key());
    }
}

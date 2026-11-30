<?php

namespace App\Modules\Work;

use App\Modules\Assignment\Models\Assignment;
use App\Modules\Config\Parameters;
use App\Modules\Work\Models\WorkReport;
use App\Support\Locale\DateText;
use Illuminate\Validation\ValidationException;

/** Aturan tanggal kerja dan kegagalan bersama WRK. */
class WorkRules
{
    public function __construct(private readonly Parameters $parameters) {}

    /**
     * Tanggal yang boleh dilaporkan: hari ini menurut zona site sampai `wrk.backdate_max_days` hari ke belakang (keputusan pemilik proyek
     * 2026-11-29, agar shift malam dapat mengirim sesudah tengah malam). TODO-DEC-03
     */
    public function assertWindow(Assignment $placement, string $date): void
    {
        $now = now($placement->site->timezone);
        $earliest = $now->copy()->subDays($this->backdateDays())->toDateString();

        if ($date < $earliest || $date > $now->toDateString()) {
            self::fail('work_date', 'window', ['from' => DateText::date($earliest), 'to' => DateText::date($now->toDateString())]);
        }
    }

    public function backdateDays(): int
    {
        return (int) $this->parameters->get('wrk.backdate_max_days'); // TODO-DEC-03
    }

    /** Draf berikutnya sesudah dikembalikan: revisi baru yang menyalin isi dan foto revisi sebelumnya; riwayat tetap. */
    public static function draftRevision(WorkReport $report): Models\WorkReportVersion
    {
        $current = $report->current();

        if ($current->status === 'draft') {
            return $current;
        }

        $next = $report->versions()->create(['revision' => $report->revision + 1, 'answers' => $current->answers, 'status' => 'draft']);
        $current->photos->each(fn (Models\WorkReportPhoto $p) => $next->photos()->create($p->only(['field_key', 'path', 'mime', 'sha256', 'uploaded_by'])));
        $report->update(['revision' => $next->revision, 'status' => 'draft']);

        return $next;
    }

    /** @param array<string, mixed> $params */
    public static function fail(string $field, string $reason, array $params = []): never
    {
        throw ValidationException::withMessages([$field => __('wrk::wrk.errors.'.$reason, $params)]);
    }
}

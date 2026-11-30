<?php

namespace App\Modules\Audit\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Audit\AuditQuery;
use App\Modules\Config\Parameters;
use App\Support\Audit\AuditLogger;
use App\Support\Audit\Redactor;
use App\Support\Export\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * UI-AUD-01 /audit. Hanya baca (tidak ada ubah/hapus). Membaca, membuka detail, dan mengekspor audit ikut dicatat.
 */
class AuditController extends Controller
{
    private const FILTERS = ['search', 'result', 'from', 'to', 'domain', 'critical'];

    public function __construct(private readonly AuditQuery $query, private readonly AuditLogger $audit) {}

    public function index(Request $request)
    {
        $user = $request->user();
        $filters = array_filter($request->only(self::FILTERS), fn ($v) => $v !== null && $v !== '');

        $rows = $this->query->filter($this->query->visible($user), $filters)->orderByDesc('id')->paginate(15)
            ->withPath($request->url())->appends($request->query());

        $this->audit->record('audit.viewed', actor: $user, metadata: ['filters' => $filters, 'count' => $rows->total()]);

        return view('audit::index', [
            'rows' => $rows, 'filters' => $filters,
            'actors' => User::query()->whereIn('id', $rows->pluck('actor_id')->filter()->unique())->pluck('name', 'id'),
            'domains' => $this->query->domainChoices($user),
        ]);
    }

    public function show(Request $request, int $entry)
    {
        $user = $request->user();
        $row = $this->query->visible($user)->whereKey($entry)->first() ?? abort(404);

        $this->audit->record('audit.entry.viewed', actor: $user, object: [$row::class, $row->id]);

        return view('audit::show', ['row' => $row, 'actor' => $row->actor_id ? User::find($row->actor_id) : null]);
    }

    public function export(Request $request, Parameters $parameters): StreamedResponse
    {
        $user = $request->user();
        $filters = array_filter($request->only(self::FILTERS), fn ($v) => $v !== null && $v !== '');
        $cap = (int) $parameters->get('aud.export_max_rows'); // TODO-DEC-08
        $query = $this->query->filter($this->query->visible($user), $filters)->orderBy('id');
        $rows = min($query->count(), $cap);

        // Ekspor dicatat SEBELUM file keluar; bila audit gagal ditulis, tidak ada file (aturan 11).
        DB::transaction(fn () => $this->audit->record('audit.exported', actor: $user, critical: true, metadata: ['rows' => $rows, 'filters' => $filters]));

        return response()->streamDownload(function () use ($query, $cap) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['id', 'occurred_at', 'actor_id', 'action', 'object_type', 'object_id', 'object_version', 'result', 'critical', 'ip', 'correlation_id', 'metadata']);

            $query->limit($cap)->get()->each(fn ($r) => fputcsv($out, array_map([self::class, 'cell'], [
                $r->id, $r->occurred_at?->toIso8601String(), $r->actor_id, $r->action, $r->object_type, $r->object_id, $r->object_version, $r->result,
                $r->critical ? '1' : '0', self::maskIp($r->ip), $r->correlation_id, json_encode(Redactor::redact($r->metadata ?? []), JSON_UNESCAPED_UNICODE),
            ])));

            fclose($out);
        }, 'audit-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function review(Request $request): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'date'], 'to' => ['required', 'date', 'after_or_equal:from'], 'note' => ['required', 'string', 'min:5', 'max:500']]);

        $this->audit->record('audit.reviewed', actor: $request->user(), critical: true, metadata: $data);

        return back()->with('feedback', ['type' => 'success', 'message' => __('audit::audit.ui.review_recorded'), 'id' => 'REV-'.Str::upper(Str::random(6))]);
    }

    /** IP dimasker pada ekspor (data pribadi): oktet/grup terakhir diganti x. */
    public static function maskIp(?string $ip): ?string
    {
        if ($ip === null || $ip === '') {
            return $ip;
        }

        return str_contains($ip, ':') ? preg_replace('/[0-9a-f]+$/i', 'x', $ip) : preg_replace('/\d+$/', 'x', $ip);
    }

    /** Mencegah injeksi rumus spreadsheet pada sel CSV. */
    public static function cell(mixed $value): mixed
    {
        return Csv::cell($value);
    }
}

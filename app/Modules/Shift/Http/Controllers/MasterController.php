<?php

namespace App\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Shift\Actions\DeactivateCalendarException;
use App\Modules\Shift\Actions\DeactivateShiftPattern;
use App\Modules\Shift\Actions\DeactivateShiftTemplate;
use App\Modules\Shift\Actions\SaveCalendarException;
use App\Modules\Shift\Actions\SaveShiftPattern;
use App\Modules\Shift\Actions\SaveShiftTemplate;
use App\Modules\Shift\Models\ShiftCalendarException;
use App\Modules\Shift\Models\ShiftPattern;
use App\Modules\Shift\Models\ShiftTemplate;
use App\Modules\Shift\ShiftAccess;
use App\Modules\Shift\ShiftScope;
use App\Modules\Site\Models\Site;
use App\Support\Http\RespondsWithFeedback;
use App\Support\Time\BusinessDate;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** SHF-001 dan SHF-005: template, pola rotasi, dan tanggal pengecualian. */
class MasterController extends Controller
{
    use RespondsWithFeedback;

    private const TEMPLATE = ['code', 'name', 'site_id', 'start_time', 'end_time', 'break_start', 'break_minutes', 'effective_from', 'reason'];

    public function __construct(private readonly ShiftScope $scope, private readonly ShiftAccess $access) {}

    public function templates(Request $request)
    {
        $user = $request->user();
        $rows = $this->scope->masters(ShiftTemplate::query(), $user, ['SHF.view'])->with(['versions', 'site'])->orderBy('status')->orderBy('code')->get();

        return view('shf::templates', ['rows' => $rows, 'editable' => $this->editable($user, $rows)] + $this->siteChoices($user));
    }

    public function storeTemplate(Request $request, SaveShiftTemplate $save): RedirectResponse
    {
        // Diperiksa di sini agar di luar scope tetap 404, bukan pesan penolakan pada halaman.
        $this->authorizeMaster($request, ((int) $request->input('site_id')) ?: null);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']] + $this->templateRules());

        return $this->act(fn () => $save->handle($request->user(), null, collect($data)->only(self::TEMPLATE)->all(), $data['key']), 'shf::shf.ui.saved_ok', route('shf.templates'));
    }

    public function updateTemplate(Request $request, ShiftTemplate $template, SaveShiftTemplate $save): RedirectResponse
    {
        $this->authorizeMaster($request, $template->site_id);
        $data = $request->validate(['key' => ['required', 'string', 'max:100']] + $this->templateRules());
        $version = $this->expectedVersion($request);
        $fields = collect($data)->only(['name', 'start_time', 'end_time', 'break_start', 'break_minutes', 'effective_from', 'reason'])->all();

        return $this->act(fn () => $save->handle($request->user(), $template, $fields, $data['key'], $version), 'shf::shf.ui.saved_ok', route('shf.templates'));
    }

    public function deactivateTemplate(Request $request, ShiftTemplate $template, DeactivateShiftTemplate $off): RedirectResponse
    {
        return $this->deactivate($request, $template, fn (array $d) => $off->handle($request->user(), $template, $d['reason'] ?? null, $d['key']), 'shf.templates');
    }

    public function patterns(Request $request)
    {
        $user = $request->user();
        $patterns = $this->scope->masters(ShiftPattern::query(), $user, ['SHF.view'])->with(['days.template', 'site'])->orderBy('status')->orderBy('code')->get();
        $exceptions = $this->scope->masters(ShiftCalendarException::query(), $user, ['SHF.view'])->where('status', 'active')
            ->whereDate('date', '>=', BusinessDate::now()->subDays(31)->toDateString())->with('site')->orderBy('date')->limit(200)->get();

        return view('shf::patterns', [
            'patterns' => $patterns, 'exceptions' => $exceptions, 'editable' => $this->editable($user, $patterns), 'editableExceptions' => $this->editable($user, $exceptions),
        ] + $this->siteChoices($user));
    }

    public function storePattern(Request $request, SaveShiftPattern $save): RedirectResponse
    {
        // Diperiksa di sini agar di luar scope tetap 404, bukan pesan penolakan pada halaman.
        $this->authorizeMaster($request, ((int) $request->input('site_id')) ?: null);
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'code' => ['required', 'string', 'max:30'], 'name' => ['required', 'string', 'max:100'], 'site_id' => ['nullable', 'integer'], 'days' => ['required', 'string', 'max:2000']]);
        $fields = ['days' => $this->days($data['days'])] + collect($data)->only(['code', 'name', 'site_id'])->all();

        return $this->act(fn () => $save->handle($request->user(), null, $fields, $data['key']), 'shf::shf.ui.saved_ok', route('shf.patterns'));
    }

    public function updatePattern(Request $request, ShiftPattern $pattern, SaveShiftPattern $save): RedirectResponse
    {
        $this->authorizeMaster($request, $pattern->site_id);
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'name' => ['required', 'string', 'max:100'], 'days' => ['required', 'string', 'max:2000']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $pattern, ['name' => $data['name'], 'days' => $this->days($data['days'])], $data['key'], $version), 'shf::shf.ui.saved_ok', route('shf.patterns'));
    }

    public function deactivatePattern(Request $request, ShiftPattern $pattern, DeactivateShiftPattern $off): RedirectResponse
    {
        return $this->deactivate($request, $pattern, fn (array $d) => $off->handle($request->user(), $pattern, $d['reason'] ?? null, $d['key']), 'shf.patterns');
    }

    public function storeException(Request $request, SaveCalendarException $save): RedirectResponse
    {
        // Diperiksa di sini agar di luar scope tetap 404, bukan pesan penolakan pada halaman.
        $this->authorizeMaster($request, ((int) $request->input('site_id')) ?: null);
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'site_id' => ['nullable', 'integer'], 'date' => ['required', 'string', 'max:10'], 'name' => ['required', 'string', 'max:150']]);

        return $this->act(fn () => $save->handle($request->user(), null, $data, $data['key']), 'shf::shf.ui.saved_ok', route('shf.patterns'));
    }

    public function updateException(Request $request, ShiftCalendarException $exception, SaveCalendarException $save): RedirectResponse
    {
        $this->authorizeMaster($request, $exception->site_id);
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'date' => ['required', 'string', 'max:10'], 'name' => ['required', 'string', 'max:150']]);
        $version = $this->expectedVersion($request);

        return $this->act(fn () => $save->handle($request->user(), $exception, collect($data)->only(['date', 'name'])->all(), $data['key'], $version), 'shf::shf.ui.saved_ok', route('shf.patterns'));
    }

    public function deactivateException(Request $request, ShiftCalendarException $exception, DeactivateCalendarException $off): RedirectResponse
    {
        return $this->deactivate($request, $exception, fn (array $d) => $off->handle($request->user(), $exception, $d['reason'] ?? null, $d['key']), 'shf.patterns');
    }

    private function deactivate(Request $request, Model $record, callable $call, string $to): RedirectResponse
    {
        $this->authorizeMaster($request, $record->site_id);
        $data = $request->validate(['key' => ['required', 'string', 'max:100'], 'reason' => ['nullable', 'string', 'max:500']]);

        return $this->act(fn () => $call($data), 'shf::shf.ui.deactivated_ok', route($to));
    }

    private function authorizeMaster(Request $request, ?int $siteId): void
    {
        $this->access->authorizeAny($request->user(), ShiftAccess::CONFIGURE, $this->access->siteSubject($siteId));
    }

    /** Kode template berurutan ("PAGI, MALAM, OFF") menjadi ID; OFF = libur; kode tak dikenal = -1 (ditolak Action). @return list<?int> */
    private function days(string $codes): array
    {
        $list = array_values(array_filter(array_map(fn ($c) => mb_strtoupper(trim($c)), preg_split('/[,;\n]+/', $codes) ?: []), fn ($c) => $c !== ''));
        $ids = ShiftTemplate::query()->whereIn('code', $list)->pluck('id', 'code');

        return array_map(fn (string $c) => $c === 'OFF' ? null : (int) ($ids[$c] ?? -1), $list);
    }

    /** @return array<string, mixed> */
    private function templateRules(): array
    {
        return ['code' => ['nullable', 'string', 'max:30'], 'name' => ['required', 'string', 'max:100'], 'site_id' => ['nullable', 'integer'], 'start_time' => ['nullable', 'string', 'max:5'],
            'end_time' => ['nullable', 'string', 'max:5'], 'break_start' => ['nullable', 'string', 'max:5'], 'break_minutes' => ['nullable', 'integer'], 'effective_from' => ['nullable', 'string', 'max:10'], 'reason' => ['nullable', 'string', 'max:500']];
    }

    /** @return array<int, bool> */
    private function editable(User $user, iterable $rows): array
    {
        return collect($rows)->mapWithKeys(fn (Model $r) => [$r->id => $this->access->allowsAny($user, ShiftAccess::CONFIGURE, $this->access->siteSubject($r->site_id))])->all();
    }

    /** @return array{companyWide: bool, sites: array<int, string>, canConfigure: bool} */
    private function siteChoices(User $user): array
    {
        $companyWide = $this->access->allowsAny($user, ShiftAccess::CONFIGURE, $this->access->siteSubject(null));
        $sites = Site::query()->where('status', 'active')->orderBy('name')->get()
            ->filter(fn (Site $s) => $this->access->allowsAny($user, ShiftAccess::CONFIGURE, $this->access->siteSubject($s->id)))->pluck('name', 'id')->all();

        return ['companyWide' => $companyWide, 'sites' => $sites, 'canConfigure' => $companyWide || $sites !== []];
    }
}

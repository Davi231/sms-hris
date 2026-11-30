<?php

namespace App\Modules\Attendance\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Attendance\Actions\ApplyAttendanceImport;
use App\Modules\Attendance\Actions\PreviewAttendanceImport;
use App\Modules\Config\Parameters;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** ATT-005: unggah CSV -> preview -> simpan. Berkas disimpan di sesi dan terikat pada pengunggahnya. */
class ImportController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request)
    {
        $token = (string) $request->query('token', '');
        $stored = $token !== '' ? $this->owned($request, $token) : null;

        return view('att::import', ['preview' => $stored['preview'] ?? null, 'name' => $stored['name'] ?? null, 'token' => $stored ? $token : null,
            'mode' => app(Parameters::class)->get('att.import_commit_mode')]);
    }

    public function preview(Request $request, PreviewAttendanceImport $preview): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $file = $request->file('file');
        $content = strtolower($file->getClientOriginalExtension()) === 'csv' ? (string) file_get_contents($file->getRealPath()) : null;

        if ($content === null || ! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('att::att.errors.import_unreadable')]);
        }

        $result = $preview->handle($request->user(), $content);
        $token = (string) Str::uuid();
        $request->session()->put("att.import.{$token}", ['user_id' => $request->user()->id, 'content' => $content, 'preview' => $result, 'name' => mb_substr($file->getClientOriginalName(), 0, 120)]);

        return redirect()->route('att.import', ['token' => $token]);
    }

    public function apply(Request $request, ApplyAttendanceImport $apply): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:40'], 'key' => ['required', 'string', 'max:100']]);
        $stored = $this->owned($request, $data['token']) ?? abort(404);

        $response = $this->act(fn () => $apply->handle($request->user(), $stored['content'], $data['key']), 'att::att.ui.import_ok', route('att.index'));
        $request->session()->forget("att.import.{$data['token']}");

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function owned(Request $request, string $token): ?array
    {
        $stored = $request->session()->get("att.import.{$token}");

        return is_array($stored) && ($stored['user_id'] ?? null) === $request->user()->id ? $stored : null;
    }
}

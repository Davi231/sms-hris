<?php

namespace App\Modules\Shift\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Config\Parameters;
use App\Modules\Shift\Actions\ApplyShiftImport;
use App\Modules\Shift\Actions\PreviewShiftImport;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** FR-05: unggah CSV -> preview -> simpan sebagai draf. Berkas disimpan di sesi dan terikat pada pengunggahnya. */
class ImportController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request)
    {
        $token = (string) $request->query('token', '');
        $stored = $token !== '' ? $this->owned($request, $token) : null;

        return view('shf::import', ['preview' => $stored['preview'] ?? null, 'name' => $stored['name'] ?? null, 'token' => $stored ? $token : null,
            'mode' => app(Parameters::class)->get('shf.import_commit_mode')]);
    }

    public function preview(Request $request, PreviewShiftImport $preview): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $file = $request->file('file');

        if (strtolower($file->getClientOriginalExtension()) !== 'csv') {
            throw ValidationException::withMessages(['file' => __('shf::shf.errors.import_unreadable')]);
        }

        $content = (string) file_get_contents($file->getRealPath());

        if (! mb_check_encoding($content, 'UTF-8')) {
            throw ValidationException::withMessages(['file' => __('shf::shf.errors.import_unreadable')]);
        }

        $result = $preview->handle($request->user(), $content);
        $token = (string) Str::uuid();
        $request->session()->put("shf.import.{$token}", ['user_id' => $request->user()->id, 'content' => $content, 'preview' => $result, 'name' => mb_substr($file->getClientOriginalName(), 0, 120)]);

        return redirect()->route('shf.import', ['token' => $token]);
    }

    public function apply(Request $request, ApplyShiftImport $apply): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:40'], 'key' => ['required', 'string', 'max:100']]);
        $stored = $this->owned($request, $data['token']) ?? abort(404);

        $response = $this->act(fn () => $apply->handle($request->user(), $stored['content'], $data['key']), 'shf::shf.ui.import_ok', route('shf.index'));
        $request->session()->forget("shf.import.{$data['token']}");

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function owned(Request $request, string $token): ?array
    {
        $stored = $request->session()->get("shf.import.{$token}");

        return is_array($stored) && ($stored['user_id'] ?? null) === $request->user()->id ? $stored : null;
    }
}

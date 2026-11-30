<?php

namespace App\Modules\Config\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Config\Actions\ApplyParameterImport;
use App\Modules\Config\Actions\PreviewParameterImport;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** CFG-003: unggah -> preview -> terapkan sebagai draf. Berkas dibaca di memori dan tidak disimpan; hasil preview ada di sesi pengguna. */
class ImportController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request)
    {
        $token = (string) $request->query('token', '');
        $preview = $token !== '' ? $this->owned($request, $token) : null;

        return view('cfg::import', ['preview' => $preview, 'token' => $preview ? $token : null]);
    }

    public function preview(Request $request, PreviewParameterImport $preview): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:256']]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['json', 'csv'], true)) {
            throw ValidationException::withMessages(['file' => __('cfg::cfg.errors.import_unreadable')]);
        }

        $result = $preview->handle($request->user(), (string) file_get_contents($file->getRealPath()), $extension);
        $token = (string) Str::uuid();
        $request->session()->put("cfg.import.{$token}", $result + ['name' => mb_substr($file->getClientOriginalName(), 0, 120), 'user_id' => $request->user()->id]);

        return redirect()->route('cfg.import', ['token' => $token]);
    }

    public function apply(Request $request, ApplyParameterImport $apply): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:40'], 'key' => ['required', 'string', 'max:100']]);
        $preview = $this->owned($request, $data['token']) ?? abort(404);

        $response = $this->act(fn () => $apply->handle($request->user(), $preview['rows'], $preview['hash'], $data['key']), 'cfg::cfg.ui.import_applied', route('cfg.index'));
        $request->session()->forget("cfg.import.{$data['token']}");

        return $response;
    }

    /** Hasil preview hanya milik pembuatnya. @return array<string, mixed>|null */
    private function owned(Request $request, string $token): ?array
    {
        $preview = $request->session()->get("cfg.import.{$token}");

        return is_array($preview) && ($preview['user_id'] ?? null) === $request->user()->id ? $preview : null;
    }
}

<?php

namespace App\Modules\Employee\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Config\Parameters;
use App\Modules\Employee\Actions\ApplyEmployeeImport;
use App\Modules\Employee\Actions\PreviewEmployeeImport;
use App\Modules\Employee\SensitiveData;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * EMP-003: unggah -> preview -> terapkan. Berkas dibaca di memori; isi berkas (memuat NIK) disimpan di sesi HANYA terenkripsi dan terikat pada
 * pengguna pembuatnya; preview menampilkan NIK dimasking.
 */
class ImportController extends Controller
{
    use RespondsWithFeedback;

    public function show(Request $request)
    {
        $token = (string) $request->query('token', '');
        $stored = $token !== '' ? $this->owned($request, $token) : null;

        return view('emp::import', ['preview' => $stored['preview'] ?? null, 'name' => $stored['name'] ?? null, 'token' => $stored ? $token : null,
            'mode' => app(Parameters::class)->get('emp.import_commit_mode')]);
    }

    public function preview(Request $request, PreviewEmployeeImport $preview, SensitiveData $sensitive): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'max:1024']]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension());

        if (! in_array($extension, ['json', 'csv'], true)) {
            throw ValidationException::withMessages(['file' => __('emp::emp.errors.import_unreadable')]);
        }

        $content = (string) file_get_contents($file->getRealPath());
        $result = $preview->handle($request->user(), $content, $extension);
        $token = (string) Str::uuid();
        $request->session()->put("emp.import.{$token}", [
            'user_id' => $request->user()->id, 'format' => $extension, 'content' => $sensitive->encrypt($content), 'preview' => $result, 'name' => mb_substr($file->getClientOriginalName(), 0, 120),
        ]);

        return redirect()->route('emp.import', ['token' => $token]);
    }

    public function apply(Request $request, ApplyEmployeeImport $apply, SensitiveData $sensitive): RedirectResponse
    {
        $data = $request->validate(['token' => ['required', 'string', 'max:40'], 'key' => ['required', 'string', 'max:100']]);
        $stored = $this->owned($request, $data['token']) ?? abort(404);

        $response = $this->act(fn () => $apply->handle($request->user(), $sensitive->decrypt($stored['content']), $stored['format'], $data['key']), 'emp::emp.ui.import_applied', route('emp.index'));
        $request->session()->forget("emp.import.{$data['token']}");

        return $response;
    }

    /** @return array<string, mixed>|null */
    private function owned(Request $request, string $token): ?array
    {
        $stored = $request->session()->get("emp.import.{$token}");

        return is_array($stored) && ($stored['user_id'] ?? null) === $request->user()->id ? $stored : null;
    }
}

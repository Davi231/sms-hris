<?php

namespace App\Support\Http;

use App\Support\Approval\SelfApprovalException;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Pola respons halaman aksi (dipakai semua modul): sukses dengan ID transaksi; penolakan dengan ID referensi
 * (state UI standar, CLAUDE.md). ValidationException dibiarkan naik agar tampil sebagai galat inline (kecuali konflik versi).
 */
trait RespondsWithFeedback
{
    /** Versi record yang dibawa formulir ubah (UX-14). Wajib: permintaan tanpa versi ditolak. */
    protected function expectedVersion(Request $request): string
    {
        $message = __('common.errors.stale');

        return $request->validate(['version' => ['required', 'string', 'size:64']], ['version.required' => $message, 'version.string' => $message, 'version.size' => $message])['version'];
    }

    /** @param Closure(): mixed $callback  mengembalikan model (ID dipakai sebagai ID transaksi) atau null (kunci sudah dipakai) */
    protected function act(Closure $callback, string $successKey, ?string $to = null): RedirectResponse
    {
        try {
            $result = $callback();
        } catch (ValidationException $e) {
            // UX-14, konflik versi: kembali TANPA isian lama agar formulir menampilkan data terbaru. Galat lain tetap tampil inline.
            if (! isset($e->errors()['version'])) {
                throw $e;
            }

            return back()->withErrors($e->errors());
        } catch (AuthorizationException|SelfApprovalException $e) {
            $reference = 'REF-'.Str::upper(Str::random(8));
            report($e);

            return back()->with('feedback', ['type' => 'error', 'message' => __('common.feedback.denied'), 'id' => $reference]);
        }

        $redirect = $to ? redirect($to) : back();

        if ($result === null) {
            return $redirect->with('feedback', ['type' => 'info', 'message' => __('common.feedback.duplicate'), 'id' => null]);
        }

        return $redirect->with('feedback', ['type' => 'success', 'message' => __($successKey), 'id' => is_object($result) && isset($result->id) ? 'TRX-'.$result->id : null]);
    }
}

<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Models\InboxMessage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Inbox milik sendiri: setiap query dibatasi recipient = pengguna login; pesan orang lain = 404. */
class InboxController extends Controller
{
    public function index(Request $request)
    {
        $filter = $request->query('filter') === 'unread' ? 'unread' : 'all';

        $messages = InboxMessage::query()->where('recipient_id', $request->user()->id)
            ->when($filter === 'unread', fn ($q) => $q->whereNull('read_at'))
            ->latest('id')->paginate(15)->withPath($request->url())->appends($request->query());

        return view('ntf::inbox', ['messages' => $messages, 'filter' => $filter]);
    }

    public function open(Request $request, string $publicId): RedirectResponse
    {
        $message = $this->own($request, $publicId);
        $message->read_at ??= now();
        $message->save();

        // Tujuan memeriksa izinnya sendiri (PRD J.1); rute yang tidak dikenal kembali ke inbox.
        if ($message->link_route && Route::has($message->link_route)) {
            return redirect()->route($message->link_route, $message->link_params ?? []);
        }

        return redirect()->route('inbox.index');
    }

    public function read(Request $request, string $publicId): RedirectResponse
    {
        $message = $this->own($request, $publicId);
        $message->read_at ??= now();
        $message->save();

        return back();
    }

    public function readAll(Request $request): RedirectResponse
    {
        InboxMessage::query()->where('recipient_id', $request->user()->id)->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('feedback', ['type' => 'success', 'message' => __('ntf::ntf.ui.all_read'), 'id' => null]);
    }

    private function own(Request $request, string $publicId): InboxMessage
    {
        return InboxMessage::query()->where('recipient_id', $request->user()->id)->where('public_id', $publicId)->first() ?? abort(404);
    }
}

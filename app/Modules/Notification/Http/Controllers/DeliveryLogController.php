<?php

namespace App\Modules\Notification\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Notification\Actions\RetryDelivery;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Support\Http\RespondsWithFeedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Delivery log (NTF-004): hanya status pengiriman, tanpa isi pesan. */
class DeliveryLogController extends Controller
{
    use RespondsWithFeedback;

    public function index(Request $request)
    {
        $status = (string) $request->query('status', '');

        $rows = NotificationDelivery::query()->with('message.recipient')->latest('id')
            ->when($status !== '', fn ($q) => $q->where('status', $status))
            ->paginate(15)->withPath($request->url())->appends($request->query());

        return view('ntf::log', ['rows' => $rows, 'status' => $status]);
    }

    public function retry(Request $request, NotificationDelivery $delivery, RetryDelivery $retry): RedirectResponse
    {
        return $this->act(fn () => $retry->handle($request->user(), $delivery, (string) $request->input('key')), 'ntf::ntf.ui.retried');
    }
}

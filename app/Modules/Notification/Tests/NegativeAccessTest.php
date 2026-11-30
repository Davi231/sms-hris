<?php

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Notifier;
use Tests\Support\NegativeAccess;

/*
| Akses negatif NTF (template NegativeAccess):
|  ROLE : delivery log dan retry tanpa permission NTF ditolak;
|  SCOPE: pesan inbox milik orang lain tidak ada (404);
|  URL  : URL langsung tanpa sesi diarahkan ke login.
*/

it('refuses on role, scope and direct URL', function () {
    $owner = User::factory()->create();
    app(Notifier::class)->notify('approval.task.assigned', [$owner], ['type' => 'x', 'request' => '01J'], link: ['route' => 'inbox.index']);
    $message = InboxMessage::sole();
    $delivery = NotificationDelivery::create(['message_id' => $message->id, 'channel' => 'email', 'status' => 'dead_letter', 'attempts' => 3]);
    $nobody = User::factory()->create();

    foreach ([
        NegativeAccess::case(NegativeAccess::ROLE, 'GET', '/settings/notifications', fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::ROLE, 'POST', "/settings/notifications/{$delivery->id}/retry", fn () => $nobody, 403),
        NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/inbox/{$message->public_id}", fn () => $nobody, 404),
        NegativeAccess::case(NegativeAccess::URL, 'GET', '/settings/notifications', null, 302),
        NegativeAccess::case(NegativeAccess::URL, 'POST', '/inbox/read-all', null, 302),
    ] as $case) {
        NegativeAccess::run($this, $case);
    }
});

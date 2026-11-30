<?php

use App\Models\User;
use App\Modules\Notification\Models\InboxMessage;
use App\Modules\Notification\Models\NotificationDelivery;
use App\Modules\Notification\Notifier;
use Tests\Support\NegativeAccess;
use Tests\Support\Rbac;

/*
| /inbox (milik sendiri) dan /settings/notifications (delivery log, NTF.view_log/NTF.retry).
*/

function send(User $user, string $event = 'approval.task.assigned', ?string $dedup = null): InboxMessage
{
    app(Notifier::class)->notify($event, [$user], ['type' => 'payroll.batch', 'requester' => 'Siti', 'request' => '01JABC', 'step' => 'Reviu', 'count' => '2'], link: ['route' => 'inbox.index'], dedupKey: $dedup);

    return InboxMessage::where('recipient_id', $user->id)->latest('id')->first();
}

describe('inbox', function () {
    it('lists only my own messages, newest first, with unread status', function () {
        $me = User::factory()->create();
        $other = User::factory()->create();
        send($me, dedup: 'a');
        send($other, dedup: 'b');

        $this->actingAs($me)->get(route('inbox.index'))->assertOk()->assertSee(__('ntf::ntf.events.approval.task.assigned.title'))->assertSee(__('ntf::ntf.ui.unread'));
        expect(InboxMessage::where('recipient_id', $other->id)->count())->toBe(1);
    });

    it('opens a message: marks it read and goes to the target, which checks permission itself', function () {
        $me = User::factory()->create();
        $message = send($me);

        $this->actingAs($me)->get(route('inbox.open', $message->public_id))->assertRedirect(route('inbox.index'));

        expect($message->fresh()->read_at)->not->toBeNull();
    });

    it('answers 404 for someone else\'s message and does not mark it read', function () {
        $owner = User::factory()->create();
        $message = send($owner);

        NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::SCOPE, 'GET', "/inbox/{$message->public_id}", fn () => User::factory()->create(), 404));
        NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::SCOPE, 'POST', "/inbox/{$message->public_id}/read", fn () => User::factory()->create(), 404));
        expect($message->fresh()->read_at)->toBeNull();
    });

    it('marks one or all as read and filters unread', function () {
        $me = User::factory()->create();
        $first = send($me, dedup: '1');
        send($me, dedup: '2');

        $this->actingAs($me)->post(route('inbox.read', $first->public_id))->assertRedirect();
        expect(InboxMessage::whereNull('read_at')->where('recipient_id', $me->id)->count())->toBe(1);
        $this->actingAs($me)->get(route('inbox.index', ['filter' => 'unread']))->assertOk();

        $this->actingAs($me)->post(route('inbox.read-all'))->assertRedirect();
        expect(InboxMessage::whereNull('read_at')->where('recipient_id', $me->id)->count())->toBe(0);
    });

    it('shows an empty state, in both languages, and sends guests to login', function () {
        $me = User::factory()->create();

        $this->actingAs($me)->get(route('inbox.index'))->assertOk()->assertSee(__('ntf::ntf.ui.empty_title'));
        $this->actingAs($me)->withSession(['locale' => 'en'])->get(route('inbox.index'))->assertSee('No notifications');
        auth()->logout();
        NegativeAccess::run($this, NegativeAccess::case(NegativeAccess::URL, 'GET', '/inbox', null, 302));
    });

    it('shows the unread count in the header bell and the Inbox menu is live', function () {
        $me = User::factory()->create();
        Rbac::grant($me, Rbac::role('mgr', ['PORTAL.management']));
        send($me, dedup: '1');
        send($me, dedup: '2');

        $html = $this->actingAs($me)->get(route('management.home'))->assertOk()->getContent();

        expect($html)->toContain('href="'.route('inbox.index').'"')->toContain(__('ntf::ntf.ui.unread_count', ['count' => 2]));
    });
});

describe('delivery log', function () {
    it('needs NTF.view_log; lists deliveries with their status; retry needs NTF.retry', function () {
        $user = User::factory()->create();
        $message = send($user);
        $delivery = NotificationDelivery::create(['message_id' => $message->id, 'channel' => 'email', 'status' => 'dead_letter', 'attempts' => 3, 'last_error' => 'SMTP down']);
        $viewer = User::factory()->create();
        Rbac::grant($viewer, Rbac::role('ntf-view', ['NTF.view_log']));
        $operator = User::factory()->create();
        Rbac::grant($operator, Rbac::role('ntf-op', ['NTF.view_log', 'NTF.retry']));

        $this->actingAs(User::factory()->create())->get(route('ntf.log'))->assertForbidden();
        $this->actingAs($viewer)->get(route('ntf.log'))->assertOk()->assertSee('SMTP down')->assertSee(__('ntf::ntf.status.dead_letter'))->assertDontSee(__('ntf::ntf.ui.retry'));
        $this->actingAs($viewer)->post(route('ntf.retry', $delivery), ['key' => 'k1'])->assertForbidden();
        $this->actingAs($operator)->get(route('ntf.log'))->assertOk()->assertSee(__('ntf::ntf.ui.retry'));
        $this->actingAs($operator)->post(route('ntf.retry', $delivery), ['key' => 'k1'])->assertSessionHas('feedback.type', 'success');
    });
});

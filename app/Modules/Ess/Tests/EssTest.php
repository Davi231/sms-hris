<?php

use App\Modules\Notification\Notifier;
use Tests\Support\HelpdeskFixtures as H;
use Tests\Support\Rbac;

beforeEach(function () {
    H::boot();
    $this->me = H::employee();
    $this->other = H::employee();

    foreach ([$this->me, $this->other] as $i => $worker) {
        Rbac::grant($worker['user'], Rbac::role('ess-'.$worker['user']->id, ['ESS.view', 'LEV.view', 'PAY.view', 'CTR.view', 'DOC.view']), [['own']]);
    }
});

it('shows only my own activity, and only the sections my permissions cover', function () {
    H::ticket($this->me['user'], 'OTHER', 'Tiket milik saya');
    H::ticket($this->other['user'], 'OTHER', 'Tiket orang lain');

    $this->actingAs($this->me['user'])->get('/employee/activity')->assertOk()->assertSee('Tiket milik saya')->assertDontSee('Tiket orang lain')
        ->assertSee(__('ess::ess.section.leave'))->assertDontSee(__('ess::ess.section.work'));
});

it('shows my documents page with empty states and shows my unread notices on home', function () {
    app(Notifier::class)->notify('pay.slip.published', [$this->me['user']->id]);

    $this->actingAs($this->me['user'])->get('/employee/documents')->assertOk()->assertSee(__('ess::ess.document.payslip'))->assertSee(__('ess::ess.ui.document_empty'))
        ->assertDontSee(__('ess::ess.document.kpi'));
    $this->get('/employee')->assertOk()->assertSee(__('ess::ess.ui.notices'))->assertSee(__('ntf::ntf.events.pay.slip.published.title'));
    $this->actingAs($this->other['user'])->get('/employee')->assertOk()->assertDontSee(__('ess::ess.ui.notices'));
});

<?php

namespace Tests\Support;

use App\Models\User;
use App\Modules\Assignment\Models\Assignment;
use App\Modules\Employee\Models\Employee;
use App\Modules\Helpdesk\Actions\CreateTicket;
use App\Modules\Helpdesk\Database\Seeders\HelpdeskSeeder;
use App\Modules\Helpdesk\Models\Ticket;
use App\Modules\Helpdesk\Models\TicketCategory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Pembantu test HLP. Jam SLA di test hanyalah contoh, bukan keputusan client (DEC-07). */
final class HelpdeskFixtures
{
    private const QUEUES = ['HLP.view', 'HLP.assign', 'HLP.reply', 'HLP.resolve', 'HLP.export'];

    public static function boot(): void
    {
        AttendanceFixtures::boot();
        (new HelpdeskSeeder)->run();
        Storage::fake('helpdesk');
    }

    /** @return array{user: User, employee: Employee, placement: Assignment, slot: array<string, mixed>} */
    public static function employee(?array $slot = null): array
    {
        $worker = AttendanceFixtures::worker($slot);
        Rbac::grant($worker['user'], Rbac::role('hlp-emp-'.$worker['user']->id, ['HLP.view', 'HLP.submit']), [['own']]);

        return $worker;
    }

    /** @param list<string> $permissions */
    public static function agent(array $permissions = self::QUEUES, array $scopes = [['company']]): User
    {
        $user = User::factory()->create();
        Rbac::grant($user, Rbac::role('hlp-'.$user->id, ['PORTAL.management', ...$permissions]), $scopes);

        return $user;
    }

    public static function payroll(): User
    {
        return self::agent(['HLP.queue_payroll']);
    }

    public static function confidential(): User
    {
        return self::agent(['HLP.confidential']);
    }

    public static function category(string $code): TicketCategory
    {
        return TicketCategory::query()->where('code', $code)->sole();
    }

    public static function ticket(User $owner, string $category = 'OTHER', string $subject = 'Contoh tiket', array $data = []): Ticket
    {
        return app(CreateTicket::class)->handle($owner, $data + ['category_id' => self::category($category)->id, 'subject' => $subject, 'message' => 'Isi tiket.'], (string) Str::uuid());
    }
}

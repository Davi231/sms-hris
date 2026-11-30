<?php

namespace App\Modules\Notification;

/**
 * Registri event notifikasi (NTF-002). Setiap event punya template (lang ntf::ntf.events.<key>.title|body) yang
 * HANYA boleh memakai parameter dari daftar ini; isi tidak memuat nominal atau dokumen sensitif.
 */
final class NotificationEvents
{
    /** Parameter yang boleh dipakai template mana pun (nama, ID opaque, jumlah kecil). */
    public const PARAMS = ['type', 'requester', 'delegator', 'step', 'request', 'count'];

    /** @return array<string, array{params: list<string>, icon: string, channels: list<string>}> */
    public static function all(): array
    {
        $base = ['params' => self::PARAMS, 'channels' => ['email']];

        return [
            'approval.task.assigned' => $base + ['icon' => 'clipboard-document-check'],
            'approval.task.reminder' => $base + ['icon' => 'clock'],
            'approval.request.approved' => $base + ['icon' => 'check-circle'],
            'approval.request.rejected' => $base + ['icon' => 'x-circle'],
            'approval.request.returned' => $base + ['icon' => 'arrow-uturn-left'],
            'approval.request.cancelled' => $base + ['icon' => 'no-symbol'],
            'approval.delegation.granted' => $base + ['icon' => 'user-plus'],
            'document.rejected' => $base + ['icon' => 'shield-exclamation'],
            'shf.schedule.published' => $base + ['icon' => 'calendar-days'],
            'shf.shift.reminder' => $base + ['icon' => 'clock'],
            'per.review.published' => $base + ['icon' => 'chart-bar-square'],
            'car.application.received' => $base + ['icon' => 'paper-airplane'],
            'car.interview.scheduled' => $base + ['icon' => 'calendar-days'],
            'car.offer.available' => $base + ['icon' => 'gift'],
            'ctr.contract.sent' => $base + ['icon' => 'document-check'],
            'pay.slip.published' => $base + ['icon' => 'wallet'],
            'ctr.contract.expiring' => $base + ['icon' => 'clock'],
            'trn.training.assigned' => $base + ['icon' => 'academic-cap'],
            'trn.certificate.expiring' => $base + ['icon' => 'clock'],
            'rei.claim.paid' => $base + ['icon' => 'banknotes'],
            'hlp.ticket.new' => $base + ['icon' => 'lifebuoy'],
            'hlp.ticket.reply' => $base + ['icon' => 'chat-bubble-left-right'],
            'hlp.ticket.assigned' => $base + ['icon' => 'user-plus'],
            'hlp.ticket.status' => $base + ['icon' => 'arrow-path'],
            'hlp.ticket.escalated' => $base + ['icon' => 'exclamation-triangle'],
        ];
    }

    public static function has(string $key): bool
    {
        return isset(self::all()[$key]);
    }

    /** @return array{params: list<string>, icon: string, channels: list<string>}|null */
    public static function definition(string $key): ?array
    {
        return self::all()[$key] ?? null;
    }
}

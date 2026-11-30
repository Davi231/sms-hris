@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'rejected' => 'rejected', 'published' => 'approved', 'closed' => 'rejected', 'cancelled' => 'rejected', 'expired' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('ats::ats.status.'.$status)" />

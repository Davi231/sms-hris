@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'active' => 'approved', 'closing' => 'pending', 'closed' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('pro::pro.status.'.$status)" />

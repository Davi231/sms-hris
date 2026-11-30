@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'approved' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'payment_pending' => 'pending', 'paid' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('rei::rei.status.'.$status)" />

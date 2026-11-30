@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'clearance' => 'pending', 'settlement' => 'pending', 'offboarded' => 'approved', 'archived' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('off::off.status.'.$status)" />

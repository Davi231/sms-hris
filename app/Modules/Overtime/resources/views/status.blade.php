@php $tone = ['draft' => 'pending', 'in_review' => 'pending', 'approved' => 'approved', 'realized' => 'pending', 'verified' => 'approved', 'exported' => 'approved', 'declined' => 'rejected', 'returned' => 'new', 'rejected' => 'rejected', 'cancelled' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('ovt::ovt.status.'.$status)" />

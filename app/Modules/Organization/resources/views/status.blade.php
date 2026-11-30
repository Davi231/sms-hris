@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'active' => 'approved', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'inactive' => 'rejected', 'pending' => 'pending'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('org::org.status.'.$status)" />

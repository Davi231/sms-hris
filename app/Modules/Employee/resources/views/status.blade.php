@php $tone = ['draft' => 'new', 'validated' => 'pending', 'active' => 'approved', 'inactive' => 'rejected', 'in_review' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected', 'returned' => 'new', 'cancelled' => 'rejected', 'applied' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('emp::emp.status.'.$status)" />

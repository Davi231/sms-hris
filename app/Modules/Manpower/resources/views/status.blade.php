@php $tone = ['draft' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'approved' => 'approved', 'partial' => 'pending', 'filled' => 'approved', 'closed' => 'new'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('man::man.status.'.$status)" />

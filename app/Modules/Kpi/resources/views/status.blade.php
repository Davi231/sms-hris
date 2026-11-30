@php $tone = ['draft' => 'new', 'assigned' => 'new', 'calculated' => 'new', 'submitted' => 'pending', 'in_review' => 'pending', 'returned' => 'new', 'final' => 'approved', 'active' => 'approved', 'cancelled' => 'rejected', 'retired' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('kpi::kpi.'.($set ?? 'status').'.'.$status)" />

@php $tone = ['submitted' => 'new', 'in_process' => 'pending', 'completed' => 'approved', 'withdrawn' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('car::car.status.'.$status)" />

@php $tone = ['open' => 'new', 'assigned' => 'pending', 'in_progress' => 'pending', 'waiting_employee' => 'pending', 'resolved' => 'approved', 'closed' => 'approved', 'reopened' => 'new'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('hlp::hlp.status.'.$status)" />

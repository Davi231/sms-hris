@php $tone = ['queued' => 'pending', 'ready' => 'approved', 'failed' => 'rejected', 'expired' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('rpt::rpt.status.'.$status)" />

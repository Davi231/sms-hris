@php $tone = ['active' => 'approved', 'inactive' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('ben::ben.status.'.$status)" />

@php $tone = ['new' => 'new', 'responded' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('cpt::cpt.status.'.$status)" />

@php $tone = ['draft' => 'new', 'active' => 'approved', 'missing' => 'rejected', 'calculated' => 'pending', 'reviewed' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('tax::tax.status.'.$status)" />

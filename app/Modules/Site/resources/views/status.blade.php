@php $tone = ['draft' => 'new', 'active' => 'approved', 'inactive' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('site::site.status.'.$status)" />

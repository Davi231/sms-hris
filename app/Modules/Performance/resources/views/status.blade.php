@php $tone = ['draft' => 'new', 'submitted' => 'pending', 'reviewed' => 'pending', 'returned' => 'new', 'approved' => 'approved', 'published' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('per::per.status.'.$status)" />

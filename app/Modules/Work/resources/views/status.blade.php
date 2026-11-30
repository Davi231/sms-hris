@php $tone = ['draft' => 'new', 'submitted' => 'pending', 'in_review' => 'pending', 'returned' => 'new', 'approved' => 'approved', 'rejected' => 'rejected', 'empty' => 'new'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('wrk::wrk.status.'.$status)" />

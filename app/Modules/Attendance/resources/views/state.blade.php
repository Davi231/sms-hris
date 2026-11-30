@php $tone = ['open' => 'pending', 'complete' => 'pending', 'validated' => 'approved', 'rejected' => 'rejected', 'draft' => 'pending', 'in_review' => 'pending', 'approved' => 'approved', 'returned' => 'new', 'cancelled' => 'rejected'][$state] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('att::att.state.'.$state)" />

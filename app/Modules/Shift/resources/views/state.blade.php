@php $tone = ['draft' => 'pending', 'in_review' => 'pending', 'published' => 'approved', 'superseded' => 'new', 'discarded' => 'rejected', 'approved' => 'approved', 'rejected' => 'rejected', 'returned' => 'new', 'cancelled' => 'rejected', 'active' => 'approved', 'inactive' => 'rejected'][$state] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('shf::shf.state.'.$state)" />

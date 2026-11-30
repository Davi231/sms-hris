@php $tone = ['draft' => 'pending', 'published' => 'approved', 'retired' => 'rejected', 'discarded' => 'rejected', 'active' => 'approved', 'ended' => 'new', 'cancelled' => 'rejected', 'scheduled' => 'pending'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('frm::frm.status.'.$status)" />

@php $tone = ['draft' => 'new', 'checklist' => 'pending', 'verified' => 'pending', 'ready' => 'pending', 'active' => 'approved', 'cancelled' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('onb::onb.status.'.$status)" />

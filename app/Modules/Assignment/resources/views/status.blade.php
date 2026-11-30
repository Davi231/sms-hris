@php $tone = ['planned' => 'pending', 'active' => 'approved', 'ended' => 'new', 'cancelled' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('asn::asn.status.'.$status)" />

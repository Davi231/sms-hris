@php $tone = ['generated' => 'new', 'in_review' => 'pending', 'returned' => 'new', 'approved' => 'approved', 'sent' => 'pending', 'signed' => 'approved', 'active' => 'approved', 'expired' => 'rejected', 'terminated' => 'rejected', 'cancelled' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('ctr::ctr.status.'.$status)" />

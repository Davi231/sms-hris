@php
    $tone = ['in_review' => 'pending', 'approved' => 'approved', 'rejected' => 'rejected', 'returned' => 'new', 'cancelled' => 'rejected'][$status] ?? 'new';
@endphp
<x-ui.status-chip :status="$tone" :label="__('apr::apr.status.'.$status)" />

@php $tone = ['draft' => 'pending', 'in_review' => 'pending', 'approved' => 'approved', 'returned' => 'new', 'rejected' => 'rejected', 'cancelled' => 'rejected', 'active' => 'approved', 'inactive' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('lev::lev.status.'.$status)" />

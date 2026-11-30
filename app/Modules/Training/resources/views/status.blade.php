@php $tone = ['assigned' => 'new', 'in_progress' => 'pending', 'completed' => 'approved', 'failed' => 'rejected', 'valid' => 'approved', 'expiring' => 'pending', 'expired' => 'rejected', 'missing' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('trn::trn.status.'.$status)" />

@php $tone = ['off' => 'new', 'leave' => 'new', 'scheduled' => 'new', 'not_yet' => 'pending', 'in_progress' => 'pending', 'present' => 'approved', 'late' => 'pending', 'incomplete' => 'rejected', 'no_record' => 'rejected', 'rejected' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('att::att.status.'.$status)" />

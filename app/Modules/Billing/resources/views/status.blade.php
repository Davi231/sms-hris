@php $tone = ['draft' => 'new', 'calculated' => 'pending', 'reviewed' => 'pending', 'in_review' => 'pending', 'returned' => 'new', 'approved' => 'approved', 'issued' => 'approved', 'paid' => 'approved', 'void' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('bil::bil.status.'.$status)" />

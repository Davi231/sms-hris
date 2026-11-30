@php $tone = ['open' => 'new', 'cutoff' => 'new', 'calculated' => 'pending', 'reviewed' => 'pending', 'in_review' => 'pending', 'approved' => 'approved', 'payment_pending' => 'pending', 'paid' => 'approved', 'reconciled' => 'approved', 'closed' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('pay::pay.status.'.$status)" />

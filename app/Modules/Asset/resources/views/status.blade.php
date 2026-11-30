@php $tone = ['available' => 'approved', 'assigned' => 'pending', 'repair' => 'pending', 'lost' => 'rejected', 'retired' => 'rejected'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('ast::ast.status.'.$status)" />

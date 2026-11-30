@php $tone = ['assigned' => 'new', 'in_progress' => 'new', 'submitted' => 'pending', 'returned' => 'new', 'final' => 'approved'][$status] ?? 'new'; @endphp
<x-ui.status-chip :status="$tone" :label="__('asm::asm.status.'.$status)" />

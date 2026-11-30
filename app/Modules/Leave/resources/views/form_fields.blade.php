{{-- Isian pengajuan bersama (karyawan, HR, kirim ulang). $leave boleh null. --}}
<x-ui.select name="leave_type_id" :label="__('lev::lev.ui.type')" :required="true" :placeholder="__('common.ui.choose')">
    @foreach ($types as $t)<option value="{{ $t->id }}" @selected((int) old('leave_type_id', $leave?->leave_type_id) === $t->id)>{{ $t->name }}@if ($t->requires_attachment) · {{ __('lev::lev.ui.needs_attachment') }}@endif</option>@endforeach
</x-ui.select>
<x-ui.input name="start_date" type="date" :label="__('lev::lev.ui.start')" :value="old('start_date', $leave?->start_date->toDateString())" :required="true" />
<x-ui.input name="end_date" type="date" :label="__('lev::lev.ui.end')" :value="old('end_date', $leave?->end_date->toDateString())" :required="true" :hint="__('lev::lev.ui.count_hint')" />
<x-ui.input name="reason" :label="__('common.ui.reason')" :value="old('reason', $leave?->reason)" :required="true" />
<x-ui.input name="attachment" type="file" accept="image/*,.pdf" :label="__('lev::lev.ui.attachment')" :hint="__('lev::lev.ui.attachment_hint')" />

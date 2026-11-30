@php use App\Support\Time\BusinessDate; @endphp
<x-ui.select name="category_id" :label="__('rei::rei.ui.category')" :required="true">@foreach ($categories as $cat)<option value="{{ $cat->id }}" @selected((int) old('category_id', $claim?->category_id) === $cat->id)>{{ $cat->name }}</option>@endforeach</x-ui.select>
<x-ui.input name="expense_date" type="date" :label="__('rei::rei.ui.expense_date')" :value="old('expense_date', $claim?->expense_date?->toDateString())" :required="true" :max="BusinessDate::today()" />
<x-ui.input name="amount" type="number" inputmode="numeric" min="1" :label="__('rei::rei.ui.amount_idr')" :value="old('amount', $claim?->amount)" :required="true" />
<x-ui.input name="description" :label="__('rei::rei.ui.note')" :value="old('description', $claim?->description)" :required="true" maxlength="500" />
<x-ui.input name="evidence" type="file" :label="__($claim ? 'rei::rei.ui.evidence_replace' : 'rei::rei.ui.evidence')" :required="$claim === null" accept=".pdf,.jpg,.jpeg,.png" />

@php use App\Support\Locale\DateText; @endphp
{{-- Rencana: tanggal, jam menurut zona site, dan durasi. --}}
<span class="tabular-nums">{{ DateText::date($overtime->work_date) }} · {{ DateText::clock($overtime->planned_start->copy()->setTimezone($overtime->timezone)) }}–{{ DateText::clock($overtime->planned_end->copy()->setTimezone($overtime->timezone)) }} {{ DateText::zoneLabel($overtime->timezone) }} · {{ __('ovt::ovt.ui.minutes', ['count' => $overtime->planned_minutes]) }}</span>

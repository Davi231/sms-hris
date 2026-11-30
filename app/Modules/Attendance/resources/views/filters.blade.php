{{-- Filter bersama daftar harian dan rekap. --}}
<div class="w-44"><x-ui.input name="from" type="date" :label="__('att::att.ui.from')" :value="$filter['from']" /></div>
<div class="w-44"><x-ui.input name="to" type="date" :label="__('att::att.ui.to')" :value="$filter['to']" /></div>
<div class="w-48"><x-ui.select name="site" :label="__('att::att.ui.site')" :placeholder="__('common.ui.all')">@foreach ($siteFilter as $id => $name)<option value="{{ $id }}" @selected($filter['site_id'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>
<div class="w-48"><x-ui.select name="project" :label="__('att::att.ui.project')" :placeholder="__('common.ui.all')">@foreach ($projectFilter as $id => $name)<option value="{{ $id }}" @selected($filter['project_id'] === (int) $id)>{{ $name }}</option>@endforeach</x-ui.select></div>

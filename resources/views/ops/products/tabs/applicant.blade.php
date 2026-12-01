@php $current = $product->requirements->keyBy('section_key'); @endphp
<form method="POST" action="{{ route('ops.products.requirements.update', $product) }}">
    @csrf @method('PUT')
    <p class="muted mt-0">Choose what the applicant must provide for this search. Personal details and current address are always collected. The applicant form only shows sections that the ordered searches need.</p>
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Needed</th><th>Section</th><th>Minimum entries</th><th>Maximum entries</th><th>Years of history</th></tr></thead>
                <tbody>
                @foreach (config('screening.sections') as $key => $section)
                    @continue(in_array($key, ['identity', 'address']))
                    @php $req = $current->get($key); @endphp
                    <tr>
                        <td><label class="check"><input type="checkbox" name="sections[{{ $key }}][enabled]" value="1" @checked(old("sections.$key.enabled", (bool) $req))><span class="sr-only">{{ $section['label'] }} needed</span></label></td>
                        <td class="cell-primary">{{ $section['label'] }}<span class="cell-sub">{{ $section['description'] }}</span></td>
                        @if ($section['repeatable'])
                            <td><input class="input input-money" type="number" min="0" max="50" name="sections[{{ $key }}][min_entries]" value="{{ old("sections.$key.min_entries", $req->min_entries ?? 1) }}" aria-label="{{ $section['label'] }} minimum entries"></td>
                            <td><input class="input input-money" type="number" min="1" max="50" name="sections[{{ $key }}][max_entries]" value="{{ old("sections.$key.max_entries", $req?->max_entries) }}" placeholder="No limit" aria-label="{{ $section['label'] }} maximum entries"></td>
                            <td><input class="input input-money" type="number" min="1" max="50" name="sections[{{ $key }}][years_history]" value="{{ old("sections.$key.years_history", $req?->years_history) }}" placeholder="—" aria-label="{{ $section['label'] }} years of history"></td>
                        @else
                            <td colspan="3" class="small muted">Single entry</td>
                        @endif
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @if ($errors->has('sections.*'))<div class="alert alert-danger mt-2"><x-icon name="alert" /><span>{{ $errors->first('sections.*') }}</span></div>@endif
    <div class="text-right mt-2"><button type="submit" class="btn btn-primary"><x-icon name="check" /> Save requirements</button></div>
</form>

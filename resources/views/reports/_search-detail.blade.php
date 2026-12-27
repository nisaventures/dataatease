@php
    $outcome = $reports->outcome($search);
    $finals = $search->results->where('state', 'final')->sortBy('id');
    $currentLabels = $search->product->resultFields->pluck('label', 'key'); // today's wording; stored labels are the fallback
@endphp
<h2>{{ $search->product->name }}</h2>
<table class="facts">
    <tr><td class="k">Result</td><td><span class="pill {{ $outcome['flag'] ? 'pill-flag' : ($outcome['clear'] ? 'pill-clear' : 'pill-neutral') }}">{{ $outcome['label'] }}</span></td></tr>
    <tr><td class="k">Completed</td><td>{{ $search->completed_at?->appDate() }}</td></tr>
    @if ($search->product->source_url)<tr><td class="k">Source</td><td>{{ parse_url($search->product->source_url, PHP_URL_HOST) }}</td></tr>@endif
</table>
@foreach ($finals as $result)
    <div class="entry">
        @if ($title = $reports->entryTitle($result->entry))<div class="entry-title">{{ $title }}</div>@endif
        <table class="facts {{ $search->product->result_layout === 'questions' ? 'qa' : '' }}">
            @foreach (($result->labels ?? []) as $key => $label)
                @continue(! array_key_exists($key, $result->data ?? []))
                @php $value = $result->data[$key]; @endphp
                <tr><td class="k">{{ $currentLabels[$key] ?? $label }}</td><td class="pre">{{ is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? \App\Support\DateFormat::display($value) : (in_array($value, ['yes', 'no'], true) ? ucfirst($value) : $value) }}</td></tr>
            @endforeach
        </table>
    </div>
@endforeach

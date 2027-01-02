@php
    $inProgress ??= false;
    $outcome = $inProgress ? null : $reports->outcome($search);
    $finals = $inProgress ? $reports->inProgressFindings($search) : $search->results->where('state', 'final')->sortBy('id');
    $currentLabels = $search->product->resultFields->pluck('label', 'key'); // today's wording; stored labels are the fallback
@endphp
<h2>{{ $search->product->name }}</h2>
<table class="facts qa">
    @if ($inProgress)
        <tr><td class="k">Result</td><td><span class="pill pill-draft">In Progress, Not Final</span></td></tr>
    @else
        <tr><td class="k">Result</td><td><span class="pill {{ $outcome['flag'] ? 'pill-flag' : ($outcome['clear'] ? 'pill-clear' : 'pill-neutral') }}">{{ $outcome['label'] }}</span></td></tr>
        <tr><td class="k">Completed</td><td>{{ $search->completed_at?->appDate() }}</td></tr>
    @endif
    @if ($search->product->source_url)<tr><td class="k">Source</td><td>{{ parse_url($search->product->source_url, PHP_URL_HOST) }}</td></tr>@endif
</table>
@foreach ($finals as $result)
    <div class="entry">
        @if ($title = $reports->entryTitle($result->entry))<div class="entry-title">{{ $title }}</div>@endif
        @if ($provided = $reports->providedFacts($result->entry))
            {{-- Round 26: what the applicant gave, then what Data At Ease verified. --}}
            <div class="entry-sub">Provided by the Applicant</div>
            <table class="facts qa">
                @foreach ($provided as $label => $value)<tr><td class="k">{{ $label }}</td><td class="pre">{{ $value }}</td></tr>@endforeach
            </table>
            <div class="entry-sub">Verified by Data At Ease</div>
        @endif
        <table class="facts qa">
            @foreach (($result->labels ?? []) as $key => $label)
                @continue(! array_key_exists($key, $result->data ?? []) || ($inProgress && in_array($result->data[$key], [null, '', []], true)))
                @php $value = $result->data[$key]; @endphp
                <tr><td class="k">{{ $currentLabels[$key] ?? $label }}</td><td class="pre">{{ \App\Services\Reports::displayValue($value) }}</td></tr>
            @endforeach
        </table>
    </div>
@endforeach

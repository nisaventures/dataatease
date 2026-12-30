@php $maxSearch = max(1, (int) ($searchesByType['rows']->max('count') ?? 1)); @endphp
<p class="small muted mt-0">{{ ['week' => 'This week', 'month' => 'This month', 'ytd' => 'Year to date', 'year' => 'Last 12 months'][$periods['searches']] }} (since {{ $searchesByType['from']->appDate() }}) · {{ number_format($searchesByType['total']) }} {{ str('search')->plural($searchesByType['total']) }}</p>
@forelse ($searchesByType['rows'] as $row)
    <div class="hbar">
        <span class="hbar-name">{{ $row['name'] }}</span>
        <span class="hbar-track" aria-hidden="true"><span class="w-{{ (int) (round($row['count'] / $maxSearch * 20) * 5) }}"></span></span>
        <span class="hbar-count num">{{ $row['count'] }}</span>
    </div>
@empty
    <div class="empty"><x-icon name="search" /><p>No searches ordered in this period.</p></div>
@endforelse

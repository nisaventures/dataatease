@extends('reports._layout')
@section('content')
    @php
        $progress ??= false;
        $all = $searches;
        $searches = $searches->filter->isCompleted()->values();
        $pending = $all->reject->isCompleted()->values();
        $outcomes = $searches->mapWithKeys(fn ($s) => [$s->id => $reports->outcome($s)]);
        $flagged = $outcomes->filter(fn ($o) => $o['flag'])->count();
        $hasRecordSearches = $searches->contains(fn ($s) => ! $s->product->foundIsGood());
        $hasVerifications = $searches->contains(fn ($s) => $s->product->foundIsGood());
    @endphp
    <h2>Report Summary</h2>
    @if ($progress)
        <div class="notebox"><strong>Progress report: this order is still in progress.</strong> {{ $searches->count() }} of {{ $all->count() }} {{ str('search')->plural($all->count()) }} {{ $searches->count() === 1 ? 'is' : 'are' }} completed. Findings are shown for completed searches only; searches still in progress may change the overall result. The full report will be available once every search is completed.</div>
    @endif
    @if ($progress && $searches->isEmpty())
    @elseif ($flagged)
        <div class="flagbox"><strong>{{ $flagged }} {{ $progress ? 'completed ' : '' }}{{ str('search')->plural($flagged) }} need{{ $flagged === 1 ? 's' : '' }} review.</strong> See the details below before making any decision, and follow the adverse action process if you intend to act on this information.</div>
    @else
        <div class="clearbox"><strong>{{ $progress ? 'No completed searches need review so far.' : 'No searches need review.' }}</strong>
            @if ($progress) No records were found and no discrepancies were reported in the completed searches.
            @elseif ($hasRecordSearches && $hasVerifications) No records were found, and every verification was confirmed without discrepancies.
            @elseif ($hasVerifications) Every verification was confirmed without discrepancies.
            @else No records were found in the searches below.
            @endif</div>
    @endif
    <table class="summary">
        <thead><tr><th>Search</th><th>Result</th><th>Completed</th></tr></thead>
        <tbody>
        @foreach ($searches as $search)
            <tr>
                <td><strong>{{ $search->product->name }}</strong></td>
                <td><span class="pill {{ $outcomes[$search->id]['flag'] ? 'pill-flag' : ($outcomes[$search->id]['clear'] ? 'pill-clear' : 'pill-neutral') }}">{{ $outcomes[$search->id]['label'] }}</span></td>
                <td>{{ $search->completed_at?->appDate() }}</td>
            </tr>
        @endforeach
        @foreach ($pending as $search)
            <tr>
                <td><strong>{{ $search->product->name }}</strong></td>
                <td><span class="pill pill-neutral">In Progress</span></td>
                <td>—</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    @if ($searches->isNotEmpty())
        <div class="page-break"></div>
        <h1>{{ $progress ? 'Completed Search Details' : 'Search Details' }}</h1>
        @foreach ($searches as $search)
            @include('reports._search-detail')
        @endforeach
    @endif

@endsection

@section('appendix')
    @foreach ($rightsPages as $page)
        <div class="page-break notice"><img src="{{ $page }}" alt="A Summary of Your Rights Under the Fair Credit Reporting Act, page {{ $loop->iteration }}"></div>
    @endforeach
@endsection

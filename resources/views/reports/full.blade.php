@extends('reports._layout')
@section('content')
    @php
        $outcomes = $searches->mapWithKeys(fn ($s) => [$s->id => $reports->outcome($s)]);
        $flagged = $outcomes->filter(fn ($o) => $o['flag'])->count();
        $hasRecordSearches = $searches->contains(fn ($s) => ! $s->product->isVerification());
        $hasVerifications = $searches->contains(fn ($s) => $s->product->isVerification());
    @endphp
    <h2>Report Summary</h2>
    @if ($flagged)
        <div class="flagbox"><strong>{{ $flagged }} {{ str('search')->plural($flagged) }} need{{ $flagged === 1 ? 's' : '' }} review.</strong> See the details below before making any decision, and follow the adverse action process if you intend to act on this information.</div>
    @else
        <div class="clearbox"><strong>No searches need review.</strong>
            @if ($hasRecordSearches && $hasVerifications) No records were found, and every verification was confirmed without discrepancies.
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
        </tbody>
    </table>

    <div class="page-break"></div>
    <h1>Search Details</h1>
    @foreach ($searches as $search)
        @include('reports._search-detail')
    @endforeach

@endsection

@section('appendix')
    @foreach ($rightsPages as $page)
        <div class="page-break notice"><img src="{{ $page }}" alt="A Summary of Your Rights Under the Fair Credit Reporting Act, page {{ $loop->iteration }}"></div>
    @endforeach
@endsection

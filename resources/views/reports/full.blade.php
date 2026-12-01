@extends('reports._layout')
@section('content')
    @php
        $outcomes = $searches->mapWithKeys(fn ($s) => [$s->id => $reports->outcome($s)]);
        $flagged = $outcomes->filter(fn ($o) => $o['flag'])->count();
    @endphp
    <h2>Report summary</h2>
    @if ($flagged)
        <div class="flagbox"><strong>{{ $flagged }} {{ str('search')->plural($flagged) }} need{{ $flagged === 1 ? 's' : '' }} review.</strong> See the details below before making any decision, and follow the adverse action process if you intend to act on this information.</div>
    @else
        <div class="clearbox"><strong>No records or discrepancies were found</strong> in the searches below.</div>
    @endif
    <table class="summary">
        <thead><tr><th>Search</th><th>Result</th><th>Completed</th></tr></thead>
        <tbody>
        @foreach ($searches as $search)
            <tr>
                <td><strong>{{ $search->product->name }}</strong></td>
                <td><span class="pill {{ $outcomes[$search->id]['flag'] ? 'pill-flag' : ($search->record_found === false ? 'pill-clear' : 'pill-neutral') }}">{{ $outcomes[$search->id]['label'] }}</span></td>
                <td>{{ $search->completed_at?->appDate() }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>

    <div class="page-break"></div>
    <h1>Search details</h1>
    @foreach ($searches as $search)
        @include('reports._search-detail')
    @endforeach

    @if ($rightsPages)
        @foreach ($rightsPages as $page)
            <div class="page-break notice"><img src="{{ $page }}" alt="A Summary of Your Rights Under the Fair Credit Reporting Act, page {{ $loop->iteration }}"></div>
        @endforeach
    @endif
@endsection

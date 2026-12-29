@extends('reports._layout')
@section('content')
    @php
        $progress ??= false;
        $all = $searches;
        $searches = $searches->filter->isCompleted()->values();
        $pending = $all->reject->isCompleted()->values();
        $outcomes = $searches->mapWithKeys(fn ($s) => [$s->id => $reports->outcome($s)]);
    @endphp
    <h2>Report Summary</h2>
    @if ($progress)
        <div class="notebox"><strong>Progress report: this order is still in progress.</strong> {{ $searches->count() }} of {{ $all->count() }} {{ str('search')->plural($all->count()) }} {{ $searches->count() === 1 ? 'is' : 'are' }} completed. Findings saved so far on searches still in progress are shown separately as not final, and may change the overall result. The full report will be available once every search is completed.</div>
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

    @php $drafts = $progress ? $pending->filter(fn ($s) => $reports->inProgressFindings($s)->isNotEmpty())->values() : collect(); @endphp
    @if ($drafts->isNotEmpty())
        <div class="page-break"></div>
        <h1>In-Progress Search Details</h1>
        <div class="notebox draftbox"><strong>In Progress, Not Final.</strong> Data At Ease is still working on the searches below. Their findings may change and should not be used for a hiring decision until each search is completed.</div>
        @foreach ($drafts as $search)
            @include('reports._search-detail', ['inProgress' => true])
        @endforeach
    @endif

@endsection

@section('appendix')
    @include('reports._rights')
@endsection

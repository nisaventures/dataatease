@extends('reports._layout')
@section('content')
    @foreach ($searches as $search)
        @include('reports._search-detail')
    @endforeach
    <p class="small muted">This is the report for one search. The full Employment Screening report is issued when every search on the order is completed.</p>
@endsection

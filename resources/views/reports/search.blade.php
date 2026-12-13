@extends('reports._layout')
@section('content')
    @foreach ($searches as $search)
        @include('reports._search-detail')
    @endforeach
    <p class="small muted">This report covers a single search. The complete Employment Screening Report will be issued once every search on this order has been completed.</p>
@endsection

@extends('reports._layout')
@section('content')
    {{-- Blank authorization for a Batch Order (round 25): printed, signed by hand and uploaded with the Excel file. --}}
    <h2>Disclosure and Authorization</h2>
    @include('reports._release-text', ['pages' => $pages])
    <table class="facts auth-facts sign-lines">
        <tr><td class="k">Applicant Full Name (Print)</td><td>&nbsp;</td></tr>
        <tr><td class="k">Signature</td><td>&nbsp;</td></tr>
        <tr><td class="k">Date ({{ \App\Support\DateFormat::placeholder() }})</td><td>&nbsp;</td></tr>
    </table>
@endsection

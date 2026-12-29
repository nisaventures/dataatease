@extends('reports._layout')
@section('content')
    {{-- Signed by hand on screen while the form was completed on the applicant's behalf (round 25: same layout as the signed authorization). --}}
    <h2>Signed Disclosure and Authorization</h2>
    @include('reports._release-text', ['pages' => $pages])
    <table class="facts auth-facts">
        <tr><td class="k">Applicant Full Name</td><td>{{ $typedName }}</td></tr>
        <tr><td class="k">Signature</td><td><img src="{{ $signature }}" alt="Signature of {{ $typedName }}" class="auth-signature"></td></tr>
        <tr><td class="k">Date and Time</td><td>{{ $signedAt->appDateTime() }} {{ $signedAt->format('T') }}</td></tr>
        <tr><td class="k">IP Address</td><td>{{ $ip ?: '—' }}</td></tr>
        <tr><td class="k">Signed</td><td>By hand on screen, in the presence of {{ \App\Support\Text::sentenceEnd((string) $witness) }}</td></tr>
    </table>
@endsection

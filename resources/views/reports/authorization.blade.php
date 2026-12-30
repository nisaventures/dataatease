@extends('reports._layout')
@section('content')
    {{-- Signed authorization (round 24): one page. The authorization text exactly as the applicant
         signed it (with the client's and applicant's names filled in), then the signing details. --}}
    @php
        $fill = fn ($text) => \App\Support\Text::fill((string) $text, ['{company}' => $order->company->name, '{applicant}' => $order->applicant->fullName()]);
        $signed = $consents->filter(fn ($c) => $c->typed_name || $c->signature_document_id)->values();
    @endphp
    <h2>Signed Disclosure and Authorization</h2>
    @forelse ($signed as $consent)
        <div class="auth-body">
            @foreach (preg_split('/\R{2,}/', trim($fill($consent->version?->body))) as $paragraph)
                <p>{!! nl2br(e(trim($paragraph)), false) !!}</p>
            @endforeach
        </div>
        <table class="facts auth-facts">
            <tr><td class="k">Electronic Signature</td><td>“{{ $consent->typed_name }}”</td></tr>
            @php
                // The handwritten signature: the one drawn with this consent, otherwise the applicant's signature drawn
                // on screen for this order (signed release); older orders may only have an uploaded signed copy.
                $sigData = \App\Support\DrawnSignature::dataUrl($consent->signature_document_id)
                    ?? \App\Support\DrawnSignature::dataUrl($order->documents()->where('category', 'signature')->latest('id')->value('id'));
            @endphp
            @if ($sigData)
                <tr><td class="k">Signature</td><td><img src="{{ $sigData }}" alt="Signature" class="auth-signature"></td></tr>
            @elseif ($release)
                <tr><td class="k">Signature</td><td>Handwritten, on the signed authorization uploaded {{ $release->created_at->appDateTime() }} ({{ $release->original_name }})</td></tr>
            @else
                <tr><td class="k">Signature</td><td>Typed electronic signature only (no handwritten signature was collected)</td></tr>
            @endif
            <tr><td class="k">Date and Time</td><td>{{ $consent->signed_at->appDateTime() }} {{ $consent->signed_at->format('T') }}</td></tr>
            <tr><td class="k">IP Address</td><td>{{ $consent->ip_address ?: '—' }}</td></tr>
            <tr><td class="k">Text Fingerprint</td><td class="small">SHA-256 {{ $consent->text_sha256 }}</td></tr>
        </table>
    @empty
        @if ($release)
            <p>The applicant signed a paper authorization, uploaded {{ $release->created_at->appDateTime() }} ({{ $release->original_name }}).</p>
        @endif
    @endforelse
@endsection

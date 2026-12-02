@extends('reports._layout')
@section('content')
    <h2>Signed disclosure and authorization</h2>
    <p>The applicant's acceptance of each disclosure and authorization, with the exact wording shown at the time{{ $order->fill_mode !== 'applicant' ? ' (form completed on the applicant\'s behalf with a signed release)' : '' }}.</p>
    @foreach ($consents as $consent)
        <div class="entry">
            <div class="entry-title">{{ $consent->version?->document?->title }} · version {{ $consent->version?->version }}</div>
            <div class="pre small">{{ str_replace('{company}', $order->company->name, (string) $consent->version?->body) }}</div>
            <table class="facts">
                <tr><td class="k">{{ $consent->typed_name ? 'Electronic signature' : 'Accepted' }}</td><td>{{ $consent->typed_name ? '“'.$consent->typed_name.'”' : 'Yes' }}</td></tr>
                @php
                    // Drawn signature image (authorizations imported from the previous system).
                    $sig = $consent->signature_document_id ? \App\Models\Document::find($consent->signature_document_id) : null;
                    $sigData = $sig && str_starts_with($sig->mime, 'image/') && \Illuminate\Support\Facades\Storage::disk($sig->disk)->exists($sig->path)
                        ? 'data:'.$sig->mime.';base64,'.base64_encode(\Illuminate\Support\Facades\Storage::disk($sig->disk)->get($sig->path)) : null;
                @endphp
                @if ($sigData)<tr><td class="k">Signature</td><td><img src="{{ $sigData }}" alt="Signature" style="max-height: 60px; max-width: 260px;"></td></tr>@endif
                <tr><td class="k">Date and time</td><td>{{ $consent->signed_at->appDateTime() }} {{ $consent->signed_at->format('T') }}</td></tr>
                <tr><td class="k">IP address</td><td>{{ $consent->ip_address }}</td></tr>
                @if ($consent->copy_requested)<tr><td class="k">Copy of report</td><td>Applicant requested a free copy</td></tr>@endif
                @if ($consent->on_behalf_by_id)<tr><td class="k">Entered</td><td>On behalf of the applicant</td></tr>@endif
                <tr><td class="k">Text fingerprint</td><td class="small">SHA-256 {{ $consent->text_sha256 }}</td></tr>
            </table>
        </div>
    @endforeach
    @if ($release)
        <p><strong>Signed release on file:</strong> {{ $release->original_name }}, uploaded {{ $release->created_at->appDateTime() }}.</p>
    @endif
@endsection

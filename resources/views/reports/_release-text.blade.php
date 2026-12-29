{{-- The authorization text as the applicant signs it, paragraph by paragraph (signed PDFs and the printable form). --}}
@foreach ($pages as $page)
    <div class="auth-body">
        @foreach (preg_split('/\R{2,}/', trim(\App\Support\Text::fill((string) $page['consent']['body'], ['{company}' => $order->company->name, '{applicant}' => $order->applicant->fullName()]))) as $paragraph)
            <p>{!! nl2br(e(trim($paragraph)), false) !!}</p>
        @endforeach
    </div>
@endforeach

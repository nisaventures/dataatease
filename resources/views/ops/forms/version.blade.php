<x-layouts.ops :title="$template->name.' v'.$version->version">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.forms.index') }}">Form builder</a> <span>/</span> <a href="{{ route('ops.forms.edit', $template) }}">{{ $template->name }}</a> <span>/</span> <span>v{{ $version->version }}</span></div>
            <h1>{{ $template->name }} · version {{ $version->version }}</h1>
            <p>Published {{ $version->published_at->format('M j, Y g:i A') }} by {{ $version->publisher?->name ?? 'System' }} · {{ $version->change_note }}</p>
        </div>
    </div>
    <div class="alert alert-info"><x-icon name="lock" /><span>Published versions are frozen. This is exactly what applicants on this version see, including the consent wording.</span></div>
    <div class="stack">
        @foreach ($version->pages as $page)
            <section class="card">
                <div class="card-header"><h3>{{ $loop->iteration }}. {{ $page['title'] }}</h3><span class="small muted">{{ config('screening.page_types.'.$page['type']) }}@if ($page['applicant_only']) · applicant only @endif</span></div>
                @if ($page['body'] || ! empty($page['consent']) || $page['section_key'])
                    <div class="card-body">
                        @if ($page['body'])<p class="mt-0">{{ $page['body'] }}</p>@endif
                        @if ($page['section_key'])<p class="small muted mt-0">Collects: {{ config('screening.sections.'.$page['section_key'].'.label') }}</p>@endif
                        @if (! empty($page['consent']))
                            <p class="small muted mt-0">{{ $page['consent']['title'] }} · consent version v{{ $page['consent']['version'] }}</p>
                            <div class="consent-text">{{ $page['consent']['body'] }}</div>
                        @endif
                    </div>
                @endif
            </section>
        @endforeach
    </div>
</x-layouts.ops>

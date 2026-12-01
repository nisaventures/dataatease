@php
    $pages = $form->pages();
    $position = $form->position($page);
    $done = $form->completedKeys();
    $previous = $form->previous($page);
@endphp
<x-layouts.applicant :title="$page->title" :company="$order->company->name" :ctx="$ctx">
    <div class="stepper" aria-label="Progress">
        <progress class="stepper-progress" max="{{ $pages->count() }}" value="{{ $position }}">Step {{ $position }} of {{ $pages->count() }}</progress>
        <span class="stepper-label">Step {{ $position }} of {{ $pages->count() }}</span>
    </div>
    <nav class="step-list" aria-label="Form pages">
        @foreach ($pages as $p)
            @php $isDone = in_array($p->key, $done, true); @endphp
            @if ($p->key === $page->key)
                <span class="step-chip is-current" aria-current="step">{{ $p->title }}</span>
            @elseif ($form->isReachable($p))
                <a class="step-chip {{ $isDone ? 'is-done' : '' }}" href="{{ $ctx->route('page', ['page' => $p->key]) }}">@if ($isDone)<x-icon name="check" class="icon" />@endif {{ $p->title }}</a>
            @else
                <span class="step-chip">{{ $p->title }}</span>
            @endif
        @endforeach
    </nav>

    <h1>{{ $page->title }}</h1>
    @if ($page->body)<p class="muted">{{ $form->text($page->body) }}</p>@endif

    @if ($errors->any())
        <div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>Please check the highlighted {{ $errors->count() === 1 ? 'field' : 'fields' }}: {{ $errors->first() }}</span></div>
    @endif

    @include('application.pages.'.($page->type === 'section' ? ($page->isRepeatable() ? 'section-repeatable' : 'section') : $page->type))
</x-layouts.applicant>

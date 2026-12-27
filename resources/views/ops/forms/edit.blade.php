@php
    $typeIcons = ['content' => 'info', 'consent' => 'shield', 'signature' => 'pencil', 'section' => 'user', 'product_sections' => 'box', 'documents' => 'upload', 'review' => 'check-circle'];
@endphp
<x-layouts.ops :title="$template->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.forms.index') }}">Applicant Forms</a> <span>/</span> <span>{{ $template->name }}</span></div>
            <h1>{{ $template->name }}</h1>
            <p>{{ $template->locationLabel() }} @if ($template->is_default)· Default @endif · {{ $template->versions->first() ? 'Published v'.$template->versions->first()->version : 'Not published yet' }}</p>
        </div>
        <div class="page-actions">
            <button type="button" class="btn" data-modal-open="form-settings"><x-icon name="settings" /> Settings</button>
            <button type="button" class="btn btn-primary" data-modal-open="publish" @disabled(! $unpublished)><x-icon name="upload" /> Publish</button>
        </div>
    </div>

    @if ($unpublished)
        <div class="alert alert-info"><x-icon name="info" /><span>The draft has changes that applicants do not see yet. Publish to create a new version.</span></div>
    @endif
    @error('change_note')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror

    <div class="grid grid-3">
        <div class="stack span-2">
            <section class="card">
                <div class="card-header"><h3>Pages (Draft)</h3><span class="small muted">Shown to the applicant in this order</span></div>
                <ul class="page-list">
                    @forelse ($template->pages as $page)
                        <li>
                            <span class="page-num">{{ $loop->iteration }}</span>
                            <span class="icon-wrap tone-accent"><x-icon :name="$typeIcons[$page->type] ?? 'form'" /></span>
                            <div class="w-full">
                                <strong>{{ $page->title }}</strong>
                                <div class="xsmall muted">
                                    {{ $page->typeLabel() }}
                                    @if ($page->section_key) · {{ config("screening.sections.{$page->section_key}.label") }}@endif
                                    @if ($page->consentDocument) · {{ $page->consentDocument->title }}@endif
                                    @if ($page->applicant_only) · <strong>Applicant only</strong>@endif
                                    @if (! empty($page->settings['show_for_states'])) · Only for {{ implode(', ', $page->settings['show_for_states']) }}@endif
                                </div>
                            </div>
                            <div class="page-list-actions">
                                <form method="POST" action="{{ route('ops.forms.pages.move', [$template, $page]) }}" class="inline-form" data-no-loading>@csrf<input type="hidden" name="direction" value="up"><button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Move {{ $page->title }} up" @disabled($loop->first)><x-icon name="arrow-up" /></button></form>
                                <form method="POST" action="{{ route('ops.forms.pages.move', [$template, $page]) }}" class="inline-form" data-no-loading>@csrf<input type="hidden" name="direction" value="down"><button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Move {{ $page->title }} down" @disabled($loop->last)><x-icon name="arrow-down" /></button></form>
                                <button type="button" class="btn btn-sm btn-ghost btn-icon" data-modal-open="page-{{ $page->id }}" aria-label="Edit {{ $page->title }}"><x-icon name="pencil" /></button>
                                <form method="POST" action="{{ route('ops.forms.pages.destroy', [$template, $page]) }}" class="inline-form" data-confirm="Remove the page “{{ $page->title }}” from the draft?">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Remove {{ $page->title }}"><x-icon name="trash" /></button></form>
                            </div>
                        </li>
                    @empty
                        <li><div class="empty w-full"><x-icon name="form" /><p>No pages yet. Add the first one.</p></div></li>
                    @endforelse
                </ul>
            </section>

            <form method="POST" action="{{ route('ops.forms.pages.store', $template) }}" class="card">
                @csrf
                <div class="card-header"><h3>Add a Page</h3></div>
                <div class="card-body">@include('ops.forms._page-form', ['page' => new \App\Models\FormPage(['type' => 'content', 'is_required' => true]), 'prefix' => 'new'])</div>
                <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add Page</button></div>
            </form>
        </div>

        <div class="stack">
            <section class="card">
                <div class="card-header"><h3>Who Fills the Form</h3></div>
                <div class="card-body small">
                    <p class="mt-0">Normally the applicant. Client staff can fill it on the applicant's behalf, with a signed release upload. Data At Ease staff can complete it in an emergency.</p>
                    <p class="mb-0">Pages marked <strong>applicant only</strong> (such as the e-signature) are never shown to someone filling on behalf; the signed release replaces them.</p>
                </div>
            </section>
            <section class="card">
                <div class="card-header"><h3>Published Versions</h3></div>
                <div class="card-body">
                    @if ($template->versions->isEmpty())
                        <p class="small muted mb-0">Not published yet.</p>
                    @else
                        <ul class="timeline small">
                            @foreach ($template->versions as $version)
                                <li>
                                    <a href="{{ route('ops.forms.version', [$template, $version]) }}"><strong>v{{ $version->version }}</strong></a> · {{ $version->change_note }}
                                    <div class="muted xsmall">{{ $version->published_at->appDateTime() }} · {{ $version->publisher?->name ?? 'System' }}</div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </section>
        </div>
    </div>

    @foreach ($template->pages as $page)
        <dialog class="modal" id="page-{{ $page->id }}" aria-labelledby="page-{{ $page->id }}-title">
            <form method="POST" action="{{ route('ops.forms.pages.update', [$template, $page]) }}">
                @csrf @method('PUT')
                <div class="modal-header"><h3 id="page-{{ $page->id }}-title">Edit Page</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body">@include('ops.forms._page-form', ['prefix' => 'p'.$page->id])</div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save Page</button></div>
            </form>
        </dialog>
    @endforeach

    <dialog class="modal" id="form-settings" aria-labelledby="form-settings-title">
        <form method="POST" action="{{ route('ops.forms.update', $template) }}">
            @csrf @method('PUT')
            <div class="modal-header"><h3 id="form-settings-title">Form Settings</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <x-field name="name" label="Name" :value="$template->name" id="s-name" required />
                @include('ops.forms._scope-fields')
                <label class="check"><input type="checkbox" name="is_active" value="1" @checked($template->is_active)> Active</label>
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save</button></div>
        </form>
    </dialog>

    <dialog class="modal" id="publish" aria-labelledby="publish-title">
        <form method="POST" action="{{ route('ops.forms.publish', $template) }}">
            @csrf
            <div class="modal-header"><h3 id="publish-title">Publish Version {{ ($template->versions->first()?->version ?? 0) + 1 }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <p class="small mt-0">New applications use this version immediately, with the consent wording as it is now. Applications already started stay on the version they began with.</p>
                <x-field name="change_note" label="What Changed" type="textarea" rows="2" id="publish-note" required />
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Publish</button></div>
        </form>
    </dialog>
</x-layouts.ops>

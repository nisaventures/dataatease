<x-layouts.ops title="Applicant Forms">
    <div class="page-header">
        <div>
            <h1>Applicant Forms</h1>
            <p>Everything an applicant completes: the form pages, and the consent texts they read and sign. Each country has a default form; a state or a single client can have its own.</p>
        </div>
        <div class="page-actions"><button type="button" class="btn btn-primary" data-modal-open="new-form"><x-icon name="plus" /> New Form</button></div>
    </div>

    @include('ops.forms._tabs')

    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Form</th><th>Applies To</th><th class="text-right">Pages</th><th>Published</th><th>Status</th></tr></thead>
                <tbody>
                @forelse ($templates as $template)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.forms.edit', $template) }}">{{ $template->name }}</a>@if ($template->is_default)<span class="cell-sub">Default for {{ $template->country?->name }}</span>@endif</td>
                        <td>{{ $template->locationLabel() }}</td>
                        <td class="text-right num">{{ $template->pages_count }}</td>
                        <td>@if ($template->latestVersion) v{{ $template->latestVersion->version }}<span class="cell-sub">{{ $template->latestVersion->published_at->appDate() }}</span>@else <span class="muted">Not published</span>@endif</td>
                        <td><span class="badge {{ $template->is_active ? 'badge-completed' : '' }}">{{ $template->is_active ? 'Active' : 'Inactive' }}</span></td>
                    </tr>
                @empty
                    <tr><td colspan="5"><div class="empty"><x-icon name="form" /><p>No forms yet.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <dialog class="modal" id="new-form" aria-labelledby="new-form-title">
        <form method="POST" action="{{ route('ops.forms.store') }}">
            @csrf
            <div class="modal-header"><h3 id="new-form-title">New Form</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            <div class="modal-body">
                <x-field name="name" label="Name" required placeholder="e.g., California applicants" />
                @include('ops.forms._scope-fields', ['template' => new \App\Models\FormTemplate(['country_code' => 'US'])])
                <x-field name="copy_from" label="Start From" type="select">
                    <option value="">Blank form</option>
                    @foreach ($templates as $template)
                        <option value="{{ $template->id }}">Copy of “{{ $template->name }}”</option>
                    @endforeach
                </x-field>
            </div>
            <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Create Draft</button></div>
        </form>
    </dialog>
</x-layouts.ops>

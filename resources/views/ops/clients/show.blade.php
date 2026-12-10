<x-layouts.ops :title="$company->name">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('ops.clients.index') }}">Clients</a> <span>/</span> <span>{{ $company->name }}</span></div>
            <h1>{{ $company->name }}</h1>
            <p>
                <span class="badge {{ $company->status === 'active' ? 'badge-completed' : ($company->status === 'suspended' ? 'badge-ongoing' : '') }}">{{ ucfirst($company->status) }}</span>
                · Order IDs start with <strong>DAE-{{ $company->order_code }}-</strong> · Client since {{ $company->created_at->format('F Y') }}
            </p>
        </div>
        @can('clients.impersonate-view')
            <div class="page-actions">
                @can('billing.view')<a href="{{ route('ops.billing.invoices', ['client' => $company->id]) }}" class="btn"><x-icon name="receipt" /> Invoices</a>@endcan
                @can('clients.sign-in-as')
                    <a href="{{ route('ops.clients.preview', $company) }}" class="btn" target="_blank" rel="noopener"><x-icon name="eye" /> Read-only preview</a>
                    <button type="button" class="btn btn-primary" data-modal-open="sign-in-as"><x-icon name="user" /> Sign in as client</button>
                @else
                    <a href="{{ route('ops.clients.preview', $company) }}" class="btn" target="_blank" rel="noopener"><x-icon name="eye" /> View as client</a>
                @endcan
            </div>
        @endcan
    </div>

    @can('clients.sign-in-as')
        @php
            $signInUsers = $company->users()->where('is_active', true)->with('roles')->orderBy('name')->get();
            $defaultUser = old('user_id', $signInUsers->first(fn ($u) => $u->hasRole('Client Administrator'))?->id);
            $asErrors = $errors->getBag('signInAs');
        @endphp
        <dialog class="modal" id="sign-in-as" @if ($asErrors->any() || request()->boolean('sign-in')) data-open-on-load @endif aria-labelledby="sign-in-as-title">
            <div class="modal-header"><h3 id="sign-in-as-title">Sign in as {{ $company->name }}</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
            @if ($signInUsers->isEmpty())
                <div class="modal-body"><p class="mb-0">This client has no active users. Add a user under the Users tab first.</p></div>
            @else
                <form method="POST" action="{{ route('ops.clients.sign-in-as', $company) }}">
                    @csrf
                    <div class="modal-body stack">
                        <p class="small muted mt-0">Opens the Client Portal as the chosen user so you can set up clusters, place orders and fill in forms for the client. No password is needed. Password, two-step login and team settings stay closed. The session ends after {{ \App\Support\Impersonation::MINUTES }} minutes, and every change is recorded under your name.</p>
                        @if ($asErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', $asErrors->all()) }}</span></div>@endif
                        <x-field name="user_id" label="Sign in as" type="select" id="as-user" required>
                            @foreach ($signInUsers as $u)
                                <option value="{{ $u->id }}" @selected((string) $defaultUser === (string) $u->id)>{{ $u->name }} · {{ $u->roles->pluck('name')->implode(', ') }}</option>
                            @endforeach
                        </x-field>
                        <x-field name="reason" label="Reason" id="as-reason" required hint="For example, the client asked us by phone to place three orders. Recorded in the audit history." />
                    </div>
                    <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary"><x-icon name="user" /> Sign in</button></div>
                </form>
            @endif
        </dialog>
    @endcan

    <nav class="tabs" aria-label="Client settings">
        @foreach ($tabs as $key => $label)
            <a href="{{ route('ops.clients.show', [$company, 'tab' => $key]) }}" class="tab" @if ($tab === $key) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    @include('ops.clients.tabs.'.$tab)
</x-layouts.ops>

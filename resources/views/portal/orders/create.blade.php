<x-layouts.portal title="New Order">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>New Order</span></div>
            <h1>New Order</h1>
            <p>Enter the applicant's details and choose the searches to run.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.orders.store') }}" class="stack">
        @csrf
        <section class="card">
            <div class="card-header"><h3>1. Applicant</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="first_name" label="First Name" required autocomplete="off" />
                    <x-field name="last_name" label="Last Name" required autocomplete="off" />
                    <x-field name="email" label="Applicant's Email" type="email" required autocomplete="off" hint="The secure form link is sent here." />
                    <x-field name="phone" label="Phone (Optional)" type="tel" autocomplete="off" />
                    <x-field name="client_reference" label="Your Reference (Optional)" hint="For example, a requisition or employee number." />
                </div>
            </div>
        </section>

        @php $mode = old('search_mode', $bundles->isNotEmpty() ? 'package' : 'a_la_carte'); @endphp
        <section class="card">
            <div class="card-header row-between"><h3>2. Searches</h3>@can('packages.manage')<a href="{{ route('portal.packages.index') }}" class="small">Manage Packages</a>@endcan</div>
            <div class="card-body stack">
                <fieldset class="mode-switch" data-mode-switch>
                    <legend class="label">How Do You Want to Choose the Searches?</legend>
                    <div class="option-grid">
                        <label class="option"><input type="radio" name="search_mode" value="package" @checked($mode === 'package')>
                            <span class="option-text"><span class="option-title">Use a Package</span><span class="option-sub">A custom-built collection of searches, chosen with one click.</span></span></label>
                        <label class="option"><input type="radio" name="search_mode" value="a_la_carte" @checked($mode === 'a_la_carte')>
                            <span class="option-text"><span class="option-title">À La Carte</span><span class="option-sub">Pick each search yourself.</span></span></label>
                    </div>
                </fieldset>
                @error('products')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                @error('bundle_id')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror

                <div data-mode-panel="package" @if ($mode !== 'package') hidden @endif>
                    @forelse ($bundles as $bundle)
                        <label class="choice package-choice">
                            <input type="radio" name="bundle_id" value="{{ $bundle->id }}" @checked((int) old('bundle_id') === $bundle->id || ($bundles->count() === 1 && ! old('bundle_id')))>
                            <span>
                                <strong>{{ $bundle->name }}</strong>
                                <span class="small muted">{{ $bundle->products->count() }} {{ str('search')->plural($bundle->products->count()) }}@if ($bundle->description) · {{ $bundle->description }}@endif</span>
                                <span class="type-list mt-1">@foreach ($bundle->products as $p)<span class="type-chip">{{ $p->name }}</span>@endforeach</span>
                            </span>
                        </label>
                    @empty
                        <div class="empty"><x-icon name="layers" /><h3>No Packages Yet</h3>
                            <p>@can('packages.manage')<a href="{{ route('portal.packages.index') }}">Create a package</a> for the searches you order most, or choose à la carte.@else Your administrator can create packages. In the meantime, choose à la carte.@endcan</p></div>
                    @endforelse
                </div>

                <div data-mode-panel="a_la_carte" @if ($mode !== 'a_la_carte') hidden @endif>
                    @include('portal._search-picker', ['products' => $products, 'selected' => old('products', [])])
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>3. Who Completes the Form?</h3></div>
            <div class="card-body stack">
                <label class="choice"><input type="radio" name="fill_mode" value="applicant" @checked(old('fill_mode', 'applicant') === 'applicant')>
                    <span><strong>Email the Applicant a Secure Link</strong><span class="small muted">Recommended. The applicant enters their details and signs the authorization electronically.</span></span></label>
                <label class="choice"><input type="radio" name="fill_mode" value="client" @checked(old('fill_mode') === 'client')>
                    <span><strong>I Will Complete It on the Applicant's Behalf</strong><span class="small muted">You will need to upload the authorization signed by the applicant.</span></span></label>
                <x-field name="instructions" label="Notes for Data At Ease (Optional)" type="textarea" rows="2" />
            </div>
        </section>

        <div class="row-between">
            <a href="{{ route('portal.orders.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Place Order</button>
        </div>
    </form>
</x-layouts.portal>

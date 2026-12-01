@php $oldProducts = array_map('intval', old('products', [])); @endphp
<x-layouts.portal title="New order">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>New order</span></div>
            <h1>New order</h1>
            <p>Tell us who to screen and which searches to run.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('portal.orders.store') }}" class="stack">
        @csrf
        <section class="card">
            <div class="card-header"><h3>1. Applicant</h3></div>
            <div class="card-body">
                <div class="grid grid-2">
                    <x-field name="first_name" label="First name" required autocomplete="off" />
                    <x-field name="last_name" label="Last name" required autocomplete="off" />
                    <x-field name="email" label="Applicant's email" type="email" required autocomplete="off" hint="The secure form link is sent here." />
                    <x-field name="phone" label="Phone (optional)" type="tel" autocomplete="off" />
                    <x-field name="client_reference" label="Your reference (optional)" hint="For example a requisition or employee number." />
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>2. Searches</h3></div>
            <div class="card-body">
                @if ($bundles->isNotEmpty())
                    <x-field name="bundle_id" label="Package" type="select" hint="Your company's standard packages. You can add individual searches below.">
                        <option value="">No package</option>
                        @foreach ($bundles as $bundle)
                            <option value="{{ $bundle->id }}" @selected((int) old('bundle_id') === $bundle->id)>{{ $bundle->name }} ({{ $bundle->products->pluck('name')->implode(', ') }})</option>
                        @endforeach
                    </x-field>
                @endif
                @error('products')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                <div class="picker" data-picker>
                    <div class="picker-toolbar">
                        <label class="search-box picker-search">
                            <span class="sr-only">Find a search</span>
                            <x-icon name="search" class="icon" />
                            <input type="search" class="input" placeholder="Find a search, e.g. county, OIG, drug…" data-picker-filter autocomplete="off">
                        </label>
                        <span class="picker-count" data-picker-count aria-live="polite">{{ count($oldProducts) }} selected</span>
                        <button type="button" class="btn btn-sm btn-ghost" data-picker-clear>Clear</button>
                    </div>
                    <p class="empty-note" data-picker-empty hidden>No searches match. Try another word.</p>
                    @foreach ($products as $category => $items)
                        <details class="picker-group" data-picker-group @if ($loop->first || $items->pluck('id')->intersect($oldProducts)->isNotEmpty()) open @endif>
                            <summary>
                                <span>{{ config("screening.product_categories.$category") }}</span>
                                <span class="picker-group-meta"><span data-group-selected></span>{{ $items->count() }}</span>
                            </summary>
                            <div class="option-grid">
                                @foreach ($items as $product)
                                    <label class="option" data-option="{{ mb_strtolower($product->name.' '.$product->code.' '.config("screening.product_categories.$category")) }}">
                                        <input type="checkbox" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, $oldProducts, true))>
                                        <span class="option-text">
                                            <span class="option-title">{{ $product->name }}</span>
                                            @if ($product->description)<span class="option-sub">{{ \Illuminate\Support\Str::limit($product->description, 90) }}</span>@endif
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>
            </div>
        </section>

        <section class="card">
            <div class="card-header"><h3>3. Who completes the form?</h3></div>
            <div class="card-body stack">
                <label class="choice"><input type="radio" name="fill_mode" value="applicant" @checked(old('fill_mode', 'applicant') === 'applicant')>
                    <span><strong>Email the applicant a secure link</strong><span class="small muted">Recommended. The applicant fills in their details and signs the authorization electronically.</span></span></label>
                <label class="choice"><input type="radio" name="fill_mode" value="client" @checked(old('fill_mode') === 'client')>
                    <span><strong>I will fill it in on the applicant's behalf</strong><span class="small muted">You will need to upload the authorization signed by the applicant.</span></span></label>
                <x-field name="instructions" label="Notes for Data@Ease (optional)" type="textarea" rows="2" />
            </div>
        </section>

        <div class="row-between">
            <a href="{{ route('portal.orders.index') }}" class="btn btn-ghost">Cancel</a>
            <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Place order</button>
        </div>
    </form>
</x-layouts.portal>

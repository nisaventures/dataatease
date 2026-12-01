<x-layouts.portal title="Bulk upload">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>Bulk upload</span></div>
            <h1>Bulk upload</h1>
            <p>Invite many applicants at once from a spreadsheet. Each applicant gets their own order and secure link.</p>
        </div>
    </div>

    @if ($preview)
        @php $valid = collect($preview['rows'])->where('errors', []); $invalid = collect($preview['rows'])->reject(fn ($r) => ! $r['errors']); @endphp
        <section class="card">
            <div class="card-header"><h3>Check before sending</h3><span class="small muted">{{ $preview['file'] }}</span></div>
            <div class="card-body">
                <p class="mt-0"><strong>{{ $valid->count() }}</strong> {{ str('applicant')->plural($valid->count()) }} ready @if ($invalid->count()) · <strong class="text-danger">{{ $invalid->count() }}</strong> {{ str('row')->plural($invalid->count()) }} with problems (they will be skipped) @endif</p>
                <p class="small muted">Searches for every applicant: {{ implode(', ', $preview['products']) }}</p>
            </div>
            <div class="table-scroll">
                <table class="table">
                    <thead><tr><th>Row</th><th>Applicant</th><th>Email</th><th>Your reference</th><th>Check</th></tr></thead>
                    <tbody>
                    @foreach ($preview['rows'] as $row)
                        <tr>
                            <td class="num">{{ $row['line'] }}</td>
                            <td class="cell-primary">{{ trim($row['data']['first_name'].' '.$row['data']['last_name']) ?: '—' }}</td>
                            <td>{{ $row['data']['email'] ?: '—' }}</td>
                            <td>{{ $row['data']['client_reference'] ?: '—' }}</td>
                            <td>@if ($row['errors'])<span class="flag"><x-icon name="alert" class="icon" /> {{ implode('; ', $row['errors']) }}</span>@else<span class="badge badge-completed">Ready</span>@endif</td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="card-footer row-between">
                <form method="POST" action="{{ route('portal.orders.bulk.cancel') }}">@csrf<button type="submit" class="btn btn-ghost">Start again</button></form>
                <form method="POST" action="{{ route('portal.orders.bulk.confirm') }}">@csrf<button type="submit" class="btn btn-primary" @disabled($valid->isEmpty())><x-icon name="mail" /> Create {{ $valid->count() }} {{ str('order')->plural($valid->count()) }} and invite</button></form>
            </div>
        </section>
    @else
        <form method="POST" action="{{ route('portal.orders.bulk.preview') }}" enctype="multipart/form-data" class="stack">
            @csrf
            <section class="card">
                <div class="card-header"><h3>1. Spreadsheet</h3><a href="{{ route('portal.orders.bulk.template') }}" class="btn btn-sm"><x-icon name="download" /> Download template</a></div>
                <div class="card-body">
                    <p class="small mt-0">A CSV file with the columns <code>first_name</code>, <code>last_name</code>, <code>email</code> and optionally <code>phone</code> and <code>client_reference</code>. Up to {{ \App\Http\Controllers\Portal\BulkOrderController::MAX_ROWS }} applicants. In Excel: File → Save As → CSV.</p>
                    <x-field name="file" label="CSV file" type="file" required accept=".csv,text/csv" />
                </div>
            </section>
            <section class="card">
                <div class="card-header"><h3>2. Searches for every applicant</h3></div>
                <div class="card-body">
                    @if ($bundles->isNotEmpty())
                        <x-field name="bundle_id" label="Package" type="select">
                            <option value="">No package</option>
                            @foreach ($bundles as $bundle)<option value="{{ $bundle->id }}">{{ $bundle->name }} ({{ $bundle->products->pluck('name')->implode(', ') }})</option>@endforeach
                        </x-field>
                    @endif
                    @error('products')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                    <div class="picker" data-picker>
                        <div class="picker-toolbar">
                            <label class="search-box picker-search"><span class="sr-only">Find a search</span><x-icon name="search" class="icon" /><input type="search" class="input" placeholder="Find a search…" data-picker-filter autocomplete="off"></label>
                            <span class="picker-count" data-picker-count aria-live="polite">0 selected</span>
                            <button type="button" class="btn btn-sm btn-ghost" data-picker-clear>Clear</button>
                        </div>
                        <p class="empty-note" data-picker-empty hidden>No searches match.</p>
                        @foreach ($products as $category => $items)
                            <details class="picker-group" data-picker-group @if ($loop->first) open @endif>
                                <summary><span>{{ config("screening.product_categories.$category") }}</span><span class="picker-group-meta"><span data-group-selected></span>{{ $items->count() }}</span></summary>
                                <div class="option-grid">
                                    @foreach ($items as $product)
                                        <label class="option" data-option="{{ mb_strtolower($product->name.' '.config("screening.product_categories.$category")) }}"><input type="checkbox" name="products[]" value="{{ $product->id }}"><span class="option-text"><span class="option-title">{{ $product->name }}</span></span></label>
                                    @endforeach
                                </div>
                            </details>
                        @endforeach
                    </div>
                </div>
            </section>
            <div class="row-between">
                <a href="{{ route('portal.orders.index') }}" class="btn btn-ghost">Cancel</a>
                <button type="submit" class="btn btn-primary btn-lg"><x-icon name="check" /> Check the file</button>
            </div>
        </form>
    @endif
</x-layouts.portal>

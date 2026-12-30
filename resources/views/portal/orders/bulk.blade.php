<x-layouts.portal title="Upload Order">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>Upload Order</span></div>
            <h1>Upload Order</h1>
            <p>Place an order for one applicant from the Excel template. The applicant can complete the application online, or you can complete it in the file.</p>
        </div>
    </div>

    @if ($preview)
        <section class="card">
            <div class="card-header row-between"><h3>Check Before Placing the Order</h3><span class="small muted">{{ $preview['file'] }}</span></div>
            <div class="card-body stack">
                @error('confirm')<div class="alert alert-danger"><x-icon name="alert" /><span>{{ $message }}</span></div>@enderror
                @if ($preview['errors'])
                    <div class="alert alert-danger"><x-icon name="alert" /><div class="alert-body"><p class="mt-0"><strong>Please correct the file and upload it again:</strong></p><ul class="mb-0">@foreach ($preview['errors'] as $e)<li>{{ $e }}</li>@endforeach</ul></div></div>
                @endif
                @foreach ($preview['notes'] as $n)
                    <div class="alert alert-warning"><x-icon name="info" /><span>{{ $n }}</span></div>
                @endforeach
                <dl class="summary">
                    <dt>Applicant</dt><dd>{{ trim($preview['applicant']['first_name'].' '.$preview['applicant']['last_name']) ?: '—' }}</dd>
                    <dt>Email</dt><dd>{{ $preview['applicant']['email'] ?: '—' }}</dd>
                    <dt>Phone</dt><dd>{{ $preview['applicant']['phone'] ?: '—' }}</dd>
                    <dt>Your Reference</dt><dd>{{ $preview['client_reference'] ?: '—' }}</dd>
                    <dt>Notes for Data At Ease</dt><dd class="pre-wrap">{{ $preview['instructions'] ?: '—' }}</dd>
                    <dt>{{ $preview['bundle'] ? 'Package' : 'Searches' }}</dt>
                    <dd>@if ($preview['bundle'])<strong>{{ $preview['bundle'] }}</strong>@endif
                        @if ($preview['products'])<span class="type-list mt-1">@foreach ($preview['products'] as $p)<span class="type-chip">{{ $p }}</span>@endforeach</span>@else — @endif</dd>
                    <dt>Application</dt>
                    <dd>@if ($preview['by_client'] ?? false)
                            Completed in your file: {{ implode(', ', $preview['sections'] ?? []) }}.
                            <span class="small muted d-block mt-1">After you place the order, have the applicant sign the Disclosure and Authorization, then upload it on the order page. The order then moves to Requested.</span>
                        @else
                            We email the applicant a secure link to complete the application.
                        @endif</dd>
                </dl>
            </div>
            <div class="card-footer row-between">
                <form method="POST" action="{{ route('portal.orders.bulk.cancel') }}">@csrf<button type="submit" class="btn btn-ghost">Start Again</button></form>
                <form method="POST" action="{{ route('portal.orders.bulk.confirm') }}" class="row">
                    @csrf
                    @if (($preview['by_client'] ?? false) && ! $preview['errors'])
                        <label class="check"><input type="checkbox" name="confirm" value="1" required> The applicant provided this information.</label>
                    @endif
                    <button type="submit" class="btn btn-primary" @disabled($preview['errors'])><x-icon name="check" /> Place Order</button>
                </form>
            </div>
        </section>
    @else
        <div class="grid grid-2">
            <section class="card">
                <div class="card-header"><h3>1. Download the Template</h3></div>
                <div class="card-body stack">
                    <p class="mt-0">An Excel file made for {{ auth('client')->user()->company->name }}: the applicant's details, your packages, every search with Yes or No, and the full application (personal details, address, employers, schools, references and licenses). Instructions are next to each field.</p>
                    <div><a href="{{ route('portal.orders.bulk.template') }}" class="btn"><x-icon name="download" /> Download Excel Template</a></div>
                    <p class="small muted mb-0">Use a new copy for each applicant. Download it again whenever your packages change. If you complete the application in the file, the only step left after ordering is the applicant's signed Disclosure and Authorization.</p>
                </div>
            </section>
            <form method="POST" action="{{ route('portal.orders.bulk.preview') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-header"><h3>2. Upload the Filled-In Template</h3></div>
                <div class="card-body stack">
                    <x-field name="file" id="order-file" label="Order Template (.xlsx)" type="file" required accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hint="One applicant per file. You review it on the next screen before the order is placed." />
                </div>
                <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Check File</button></div>
            </form>
        </div>
    @endif
</x-layouts.portal>

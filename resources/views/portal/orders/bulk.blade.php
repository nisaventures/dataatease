<x-layouts.portal title="Upload Order">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <span>Upload Order</span></div>
            <h1>Upload Order</h1>
            <p>Place an order from the Excel template. Each file is one applicant, and you check everything before the order is placed.</p>
        </div>
    </div>

    @if ($preview)
        <section class="card">
            <div class="card-header row-between"><h3>Check Before Placing the Order</h3><span class="small muted">{{ $preview['file'] }}</span></div>
            <div class="card-body stack">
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
                    <dt>Form</dt><dd>We email the applicant a secure link to complete the form.</dd>
                </dl>
            </div>
            <div class="card-footer row-between">
                <form method="POST" action="{{ route('portal.orders.bulk.cancel') }}">@csrf<button type="submit" class="btn btn-ghost">Start Again</button></form>
                <form method="POST" action="{{ route('portal.orders.bulk.confirm') }}">@csrf<button type="submit" class="btn btn-primary" @disabled($preview['errors'])><x-icon name="check" /> Place Order</button></form>
            </div>
        </section>
    @else
        <div class="grid grid-2">
            <section class="card">
                <div class="card-header"><h3>1. Download the Template</h3></div>
                <div class="card-body stack">
                    <p class="mt-0">An Excel file made for {{ auth('client')->user()->company->name }}: the applicant's details, your packages in a drop-down list, and every search with Yes or No. Instructions are next to each field.</p>
                    <div><a href="{{ route('portal.orders.bulk.template') }}" class="btn"><x-icon name="download" /> Download Excel Template</a></div>
                    <p class="small muted mb-0">Use a new copy for each applicant. Download it again whenever your packages change.</p>
                </div>
            </section>
            <form method="POST" action="{{ route('portal.orders.bulk.preview') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-header"><h3>2. Upload the Filled-In Template</h3></div>
                <div class="card-body stack">
                    <x-field name="file" id="order-file" label="Order Template (.xlsx)" type="file" required accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hint="One applicant per file. Nothing is ordered until you check it on the next screen." />
                </div>
                <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Check File</button></div>
            </form>
        </div>
    @endif
</x-layouts.portal>

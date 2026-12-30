<x-layouts.portal title="Batch Order">
    <div class="page-header">
        <div>
            <div class="breadcrumbs"><a href="{{ route('portal.orders.index') }}">Orders</a> <span>/</span> <a href="{{ route('portal.orders.create') }}">New Order</a> <span>/</span> <span>Batch Order</span></div>
            <h1>Batch Order</h1>
            <p>Place an order for one applicant by completing the application in the Excel template. Upload it with the Disclosure and Authorization signed by the applicant, and the order goes straight to Data At Ease.</p>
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
                    <dt>Notes for Data At Ease</dt><dd class="pre-wrap">{{ $preview['instructions'] ?: '—' }}</dd>
                    <dt>{{ $preview['bundle'] ? 'Package' : 'Searches' }}</dt>
                    <dd>@if ($preview['bundle'])<strong>{{ $preview['bundle'] }}</strong>@endif
                        @if ($preview['products'])<span class="type-list mt-1">@foreach ($preview['products'] as $p)<span class="type-chip">{{ $p }}</span>@endforeach</span>@else — @endif</dd>
                    <dt>Application</dt><dd>{{ $preview['sections'] ? implode(', ', $preview['sections']).'.' : '—' }}</dd>
                    <dt>Signed Authorization</dt><dd>{{ $preview['release']['name'] ?? '—' }}</dd>
                </dl>
            </div>
            <div class="card-footer row-between">
                <form method="POST" action="{{ route('portal.orders.bulk.cancel') }}">@csrf<button type="submit" class="btn btn-ghost">Start Again</button></form>
                <form method="POST" action="{{ route('portal.orders.bulk.confirm') }}" class="row">
                    @csrf
                    @unless ($preview['errors'])
                        <label class="check"><input type="checkbox" name="confirm" value="1" required> The applicant provided this information and signed the authorization.</label>
                    @endunless
                    <button type="submit" class="btn btn-primary" @disabled($preview['errors'])><x-icon name="check" /> Place Order</button>
                </form>
            </div>
        </section>
    @else
        <div class="grid grid-2">
            <section class="card">
                <div class="card-header"><h3>1. Download the Files</h3></div>
                <div class="card-body stack">
                    <div class="download-step">
                        <p class="mt-0"><strong>Order Template (Excel)</strong><br><span class="small muted">Made for {{ auth('client')->user()->company->name }}: the applicant's details, your packages and searches, and the full application. Employers, schools, references and licenses have their own tabs, one per row. Instructions are next to each field.</span></p>
                        <a href="{{ route('portal.orders.bulk.template') }}" class="btn"><x-icon name="download" /> Download Excel Template</a>
                    </div>
                    <div class="download-step">
                        <p class="mt-0"><strong>Disclosure and Authorization (PDF)</strong><br><span class="small muted">Print it, and have the applicant read, sign and date it.</span></p>
                        <a href="{{ route('portal.orders.bulk.release') }}" class="btn"><x-icon name="file" /> Download Authorization</a>
                    </div>
                    <p class="small muted mb-0">Use a new copy of the template for each applicant. Download it again whenever your packages change.</p>
                </div>
            </section>
            <form method="POST" action="{{ route('portal.orders.bulk.preview') }}" enctype="multipart/form-data" class="card">
                @csrf
                <div class="card-header"><h3>2. Upload Both Files</h3></div>
                <div class="card-body stack">
                    <x-field name="file" id="order-file" label="Completed Order Template (.xlsx)" type="file" required accept=".xlsx,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" hint="One applicant per file." />
                    <x-field name="release" id="release-file" label="Signed Disclosure and Authorization" type="file" required accept=".pdf,.jpg,.jpeg,.png,.heic,.webp,application/pdf,image/*" hint="A PDF or photo of the signed pages, up to 10 MB." />
                    <p class="small muted mb-0">You review everything on the next screen before the order is placed.</p>
                </div>
                <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="upload" /> Check Files</button></div>
            </form>
        </div>
    @endif
</x-layouts.portal>

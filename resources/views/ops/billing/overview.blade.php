@php use App\Support\Money; @endphp
<x-layouts.ops title="Billing">
    <div class="page-header"><div><h1>Billing</h1><p>Invoices, payments and what is ready to bill. Amounts in {{ config('screening.currency') }}.</p></div></div>
    @include('ops.billing._tabs')

    <div class="grid grid-4 mb-2">
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-info"><x-icon name="receipt" /></span> Outstanding</div><div class="stat-value num">{{ Money::format(Money::decimal($outstanding)) }}</div><div class="stat-foot">Issued, not yet paid</div></div>
        <a class="card stat is-interactive" href="{{ route('ops.billing.invoices', ['status' => 'overdue']) }}"><div class="stat-label"><span class="stat-icon tone-danger"><x-icon name="alert" /></span> Overdue</div><div class="stat-value num">{{ Money::format(Money::decimal($overdue)) }}</div><div class="stat-foot">Past the due date</div></a>
        <a class="card stat is-interactive" href="{{ route('ops.billing.unbilled') }}"><div class="stat-label"><span class="stat-icon tone-accent"><x-icon name="clock" /></span> Ready to bill</div><div class="stat-value num">{{ Money::format(Money::decimal($unbilled)) }}</div><div class="stat-foot">Completed work not invoiced · {{ $drafts }} {{ str('draft')->plural($drafts) }}</div></a>
        <div class="card stat"><div class="stat-label"><span class="stat-icon tone-success"><x-icon name="check-circle" /></span> Received this month</div><div class="stat-value num">{{ Money::format(Money::decimal($paidThisMonth)) }}</div><div class="stat-foot">@if ($review)<a href="{{ route('ops.billing.review') }}">{{ $review }} reopened {{ str('search')->plural($review) }} to review</a>@else Payments recorded @endif</div></div>
    </div>

    <div class="table-wrap">
        <div class="table-toolbar"><strong>Ageing by client</strong><span class="small muted">Balance of issued invoices by days past due</span></div>
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Client</th><th class="text-right">Current</th><th class="text-right">1–30</th><th class="text-right">31–60</th><th class="text-right">61–90</th><th class="text-right">90+</th><th class="text-right">Total</th></tr></thead>
                <tbody>
                @forelse ($ageing as $row)
                    <tr>
                        <td class="cell-primary"><a href="{{ route('ops.billing.invoices', ['client' => $row['company']->id]) }}">{{ $row['company']->name }}</a><span class="cell-sub">{{ $row['count'] }} open {{ str('invoice')->plural($row['count']) }}</span></td>
                        @foreach (['current', '1_30', '31_60', '61_90', '90_plus'] as $b)
                            <td class="text-right num {{ $b !== 'current' && $row['buckets'][$b] ? 'text-danger' : '' }}">{{ $row['buckets'][$b] ? Money::format(Money::decimal($row['buckets'][$b])) : '—' }}</td>
                        @endforeach
                        <td class="text-right num"><strong>{{ Money::format(Money::decimal($row['total'])) }}</strong></td>
                    </tr>
                @empty
                    <tr><td colspan="7"><div class="empty"><x-icon name="receipt" /><p>No open invoices.</p></div></td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>

<x-layouts.ops title="Email templates">
    <div class="page-header">
        <div>
            <h1>Email templates</h1>
            <p>The wording of every notification email. Change it for everyone, or for one client. Emails never include personal details or attachments.</p>
        </div>
    </div>
    <div class="table-wrap">
        <div class="table-scroll">
            <table class="table">
                <thead><tr><th>Email</th><th>Sent to</th><th>Wording</th><th><span class="sr-only">Edit</span></th></tr></thead>
                <tbody>
                @foreach ($events as $key => $event)
                    @php $custom = $overrides->get($key, collect()); @endphp
                    <tr>
                        <td class="cell-primary">{{ $event['label'] }}<span class="cell-sub">{{ $event['description'] }}</span></td>
                        <td>{{ ['client' => 'Client users', 'staff' => 'Data At Ease staff', 'applicant' => 'Applicant'][$event['audience']] }}</td>
                        <td class="small">
                            {{ $custom->whereNull('company_id')->isNotEmpty() ? 'Customised' : 'Standard' }}
                            @if ($custom->whereNotNull('company_id')->isNotEmpty())<span class="cell-sub">Own wording for {{ $custom->whereNotNull('company_id')->map(fn ($t) => $t->company?->name)->implode(', ') }}</span>@endif
                        </td>
                        <td class="text-right"><a href="{{ route('ops.templates.edit', $key) }}" class="btn btn-sm btn-ghost"><x-icon name="pencil" /> Edit</a></td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
</x-layouts.ops>

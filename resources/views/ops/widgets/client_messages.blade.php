@forelse ($clientMessages as $message)
    <a class="attention-item tone-border-accent" href="{{ route('ops.cases.show', [$message->order, 'tab' => 'notes']) }}">
        <strong>{{ $message->order->applicant?->fullName() }} <span class="small muted">· {{ $message->order->reference }} · {{ $message->order->company?->name }}</span></strong>
        <span class="small">{{ \Illuminate\Support\Str::limit($message->body, 110) }}</span>
        <span class="xsmall muted">{{ $message->created_at->diffForHumans() }}</span>
    </a>
@empty
    <div class="empty"><x-icon name="check-circle" /><p>No unread client messages.</p></div>
@endforelse

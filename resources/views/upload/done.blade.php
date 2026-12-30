{{-- Shown after the candidate sends files or a message (round 25). The link is closed from now on. --}}
<x-layouts.applicant title="Sent to Data At Ease" :company="$order->company->name">
    <div class="text-center stack upload-done">
        <span class="icon-wrap tone-success icon-xl"><x-icon name="check-circle" /></span>
        <h1>Thank You</h1>
        @if ($received !== null)
            <p class="muted mb-0">
                @if (count($received) && $sentNote)
                    Your {{ count($received) === 1 ? 'file and message were' : count($received).' files and your message were' }} sent to Data At Ease.
                @elseif (count($received))
                    {{ count($received) === 1 ? 'Your file was' : 'Your '.count($received).' files were' }} sent to Data At Ease.
                @else
                    Your message was sent to Data At Ease.
                @endif
            </p>
            @if (count($received))<ul class="upload-done-list">@foreach ($received as $name)<li><x-icon name="file" /> {{ $name }}</li>@endforeach</ul>@endif
        @else
            <p class="muted mb-0">Your documents were sent to Data At Ease on {{ $docRequest->submitted_at->appDate() }}.</p>
        @endif
        <p class="muted">Nothing else is needed. For your security, this link is now closed, and you can close this window.</p>
        <p class="small muted mb-0">Need to send something else? Contact Data At Ease at <a href="mailto:assistance@dataatease.com">assistance@dataatease.com</a>.</p>
    </div>
</x-layouts.applicant>

<x-layouts.applicant title="Link not available" :company="$company">
    <div class="text-center stack">
        <span class="icon-wrap tone-warning icon-xl"><x-icon name="lock" /></span>
        @switch($reason)
            @case('submitted')
                <h1>This form has already been submitted</h1>
                <p class="muted">Thank you. No further action is required. Data At Ease will contact you if any additional information is needed.</p>
                @break
            @case('replaced')
                <h1>A newer link was sent</h1>
                <p class="muted">This link has been replaced. Please use the link in the most recent email you received.</p>
                @break
            @case('expired')
                <h1>This link has expired</h1>
                <p class="muted">For your security, form links expire after a set period. Please ask {{ $company ?? 'the company that requested your Employment Screening' }} to send a new one.</p>
                @break
            @case('session')
                <h1>Your session has ended</h1>
                <p class="muted">Please open the link in your email again. Your answers so far are saved.</p>
                @break
            @default
                <h1>This link is not valid</h1>
                <p class="muted">Please make sure you used the complete link from your email.</p>
        @endswitch
    </div>
</x-layouts.applicant>

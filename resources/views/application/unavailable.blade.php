<x-layouts.applicant title="Link Not Available" :company="$company">
    <div class="text-center stack">
        <span class="icon-wrap tone-warning icon-xl"><x-icon name="lock" /></span>
        @switch($reason)
            @case('submitted')
                <h1>This Form Has Already Been Submitted</h1>
                <p class="muted">Thank you. No further action is required. Data At Ease will contact you if any additional information is needed.</p>
                @break
            @case('replaced')
                <h1>A Newer Link Was Sent</h1>
                <p class="muted">This link has been replaced. Please use the link in the most recent email you received.</p>
                @break
            @case('expired')
                <h1>This Link Has Expired</h1>
                <p class="muted">For your security, form links expire after a set period. Please ask {{ $company ?? 'the company that requested your Employment Screening' }} to send a new one.</p>
                @break
            @case('session')
                <h1>Your Session Has Ended</h1>
                <p class="muted">Please open the link in your email again. Your answers so far are saved.</p>
                @break
            @default
                <h1>This Link Is Not Valid</h1>
                <p class="muted">Please make sure you used the complete link from your email.</p>
        @endswitch
    </div>
</x-layouts.applicant>

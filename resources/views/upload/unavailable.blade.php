<x-layouts.applicant title="Link Not Available" :company="$company">
    <div class="text-center stack">
        <span class="icon-wrap tone-warning icon-xl"><x-icon name="lock" /></span>
        <h1>This Link Is Not Available</h1>
        <p class="muted">The link may have expired, or it may be incomplete. For your security, upload links work for {{ \App\Models\DocumentRequest::DAYS_VALID }} days. Please contact Data At Ease at <a href="mailto:assistance@dataatease.com">assistance@dataatease.com</a> for a new link.</p>
    </div>
</x-layouts.applicant>

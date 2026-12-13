<div class="grid grid-2">
    <x-field name="title" label="Page Title" :value="$page->title" :id="$prefix.'-title'" required />
    <x-field name="type" label="Page Type" type="select" :id="$prefix.'-type'" required>
        @foreach (config('screening.page_types') as $key => $label)
            <option value="{{ $key }}" @selected($page->type === $key)>{{ $label }}</option>
        @endforeach
    </x-field>
    <x-field name="section_key" label="Applicant Section (for Section Pages)" type="select" :id="$prefix.'-section'">
        <option value="">—</option>
        @foreach (config('screening.sections') as $key => $section)
            <option value="{{ $key }}" @selected($page->section_key === $key)>{{ $section['label'] }}</option>
        @endforeach
    </x-field>
    <x-field name="consent_document_id" label="Consent Text (for Consent and Signature Pages)" type="select" :id="$prefix.'-consent'">
        <option value="">—</option>
        @foreach ($consents as $consent)
            <option value="{{ $consent->id }}" @selected($page->consent_document_id === $consent->id)>{{ $consent->title }} ({{ $consent->jurisdiction }})</option>
        @endforeach
    </x-field>
</div>
<x-field name="body" label="Introduction Text (Optional)" type="textarea" rows="3" :value="$page->body" :id="$prefix.'-body'" hint="Use {company} for the client's name." />
<x-field name="show_for_states" label="Only Show for Applicants in These States (Optional)" :value="implode(', ', $page->settings['show_for_states'] ?? [])" :id="$prefix.'-states'" hint="Comma-separated codes, e.g., CA, NY. Leave empty to show to everyone." />
<div class="row">
    <label class="check"><input type="checkbox" name="is_required" value="1" @checked($page->is_required)> Required</label>
    <label class="check"><input type="checkbox" name="applicant_only" value="1" @checked($page->applicant_only)> Applicant only (hidden when filled on behalf)</label>
</div>

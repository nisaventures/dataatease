@include('application.pages._uploads', ['categories' => ['applicant_id' => 'Photo ID (passport, driver\'s license, or state ID)', 'supporting' => 'Other supporting document']])
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    @if (! ($page->settings['required'] ?? false))<p class="small muted mt-2">Optional. You can continue without uploading.</p>@endif
    @include('application._nav')
</form>

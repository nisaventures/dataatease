<div class="alert alert-info">
    <x-icon name="info" />
    <div class="alert-body">
        <p>Because you are completing this form for the applicant, Data At Ease requires an Employment Screening authorization signed by the applicant.</p>
        <p>Please upload a scan or photo of the signed form.@unless ($ctx->isApplicant()) <a href="{{ $ctx->releaseUrl() }}" target="_blank" rel="noopener">Print a blank authorization for the applicant to sign</a>.@endunless</p>
    </div>
</div>
@include('application.pages._uploads', ['categories' => ['signed_release' => 'Signed authorization']])
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    <label class="check mt-2"><input type="checkbox" name="confirm" value="1" required> I confirm the applicant personally signed this authorization.</label>
    @include('application._nav')
</form>

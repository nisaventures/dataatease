<div class="alert alert-info"><x-icon name="info" /><span>Because you are completing this form for the applicant, Data@Ease needs the background check authorization signed by the applicant. Upload a scan or photo of the signed form.
    @unless ($ctx->isApplicant()) <a href="{{ route('portal.orders.release', $order) }}" target="_blank" rel="noopener">Print a blank authorization for the applicant to sign</a>.@endunless</span></div>
@include('application.pages._uploads', ['categories' => ['signed_release' => 'Signed authorization']])
<form method="POST" action="{{ $ctx->route('page.save', ['page' => $page->key]) }}">
    @csrf
    <label class="check mt-2"><input type="checkbox" name="confirm" value="1" required> I confirm the applicant personally signed this authorization.</label>
    @include('application._nav')
</form>

<nav class="tabs" aria-label="Applicant Forms">
    <a href="{{ route('ops.forms.index') }}" class="tab" @if (request()->routeIs('ops.forms.*')) aria-current="page" @endif>Form Pages</a>
    <a href="{{ route('ops.consents.index') }}" class="tab" @if (request()->routeIs('ops.consents.*')) aria-current="page" @endif>Consent Texts</a>
</nav>

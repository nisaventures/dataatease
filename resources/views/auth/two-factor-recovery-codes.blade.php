<x-layouts.auth :area="$area" title="Save your recovery codes">
    <div class="alert alert-success"><x-icon name="shield" /> <span>Two-step verification is now on.</span></div>
    <h2>Save your recovery codes</h2>
    <p class="lede">If you lose your phone, you can use each of these codes to sign in once. Store them somewhere safe, such as a password manager. They will not be shown again.</p>

    <div class="code-grid" id="recovery-codes">
        @foreach ($codes as $code)
            <code>{{ $code }}</code>
        @endforeach
    </div>

    <div class="row mt-2">
        <button type="button" class="btn" data-copy="recovery-codes"><x-icon name="copy" /> Copy codes</button>
    </div>

    <a href="{{ $area->home() }}" class="btn btn-primary btn-lg btn-block mt-3">I have saved my codes</a>
</x-layouts.auth>

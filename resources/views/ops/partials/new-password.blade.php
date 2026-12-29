{{-- A password set by Data At Ease, shown once (it is stored only as a one-way hash). --}}
@if ($set = session('new_password'))
    <div class="alert alert-success new-password" role="status">
        <x-icon name="key" />
        <span>New password for <strong>{{ $set['user'] }}</strong> ({{ $set['email'] }}):
            <code class="password-once" id="new-password">{{ $set['password'] }}</code>
            <button type="button" class="btn btn-sm" data-copy="new-password"><x-icon name="copy" /> Copy</button>
            <span class="xsmall">Shown only now. Share it with the user securely (by phone or in a separate message), not in the same email as their sign-in address.</span></span>
    </div>
@endif

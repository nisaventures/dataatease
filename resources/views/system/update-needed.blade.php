<x-layouts.auth :area="\App\Support\AuthArea::make($staffArea ? 'ops' : 'portal')" title="Update in progress">
    @if ($canUpdate)
        <h2>Database update needed</h2>
        <p class="lede">A new version of Data At Ease has been installed, but the database has not been updated yet. Apply the update to continue. Your existing data is preserved; only new tables and columns are added.</p>
        @if (session('warning'))<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ session('warning') }}</span></div>@endif
        <ul class="small muted">
            @foreach ($pending as $name)<li>{{ $name }}</li>@endforeach
        </ul>
        <form method="POST" action="{{ route('ops.system.update') }}">
            @csrf
            <button type="submit" class="btn btn-primary btn-lg btn-block"><x-icon name="refresh" /> Update database now</button>
        </form>
        <p class="small muted">Tip: take a backup in cPanel (Backup or phpMyAdmin → Export) before updating.</p>
    @else
        <h2>We are updating Data At Ease</h2>
        <p class="lede">The system is being updated and will be back shortly. Please try again in a few minutes.</p>
        @if ($staffArea)
            <p class="small muted">Data At Ease Owner: sign in to apply the database update.</p>
            <a href="{{ route('ops.login') }}" class="btn btn-primary btn-block">Sign in</a>
        @endif
    @endif
</x-layouts.auth>

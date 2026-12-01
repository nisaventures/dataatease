<nav class="tabs" aria-label="Staff and roles">
    <a href="{{ route('ops.staff.index') }}" class="tab" @if (request()->routeIs('ops.staff.*')) aria-current="page" @endif>Staff</a>
    <a href="{{ route('ops.roles.index') }}" class="tab" @if (request()->routeIs('ops.roles.*')) aria-current="page" @endif>Roles &amp; permissions</a>
</nav>

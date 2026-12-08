@props(['page'])
@php
    use App\Models\SavedView;
    [$userType, $listRoute] = SavedView::PAGES[$page];
    $user = $userType === 'staff_user' ? auth('staff')->user() : auth('client')->user();
    $area = $userType === 'staff_user' ? 'ops' : 'portal';
    $views = SavedView::query()->for($user, $page)->orderBy('name')->get();
    $current = SavedView::normalise(request()->query());
@endphp
<div class="saved-views" aria-label="Saved views">
    <span class="saved-views-label"><x-icon name="bookmark" /> Views</span>
    <a href="{{ route($listRoute) }}?view=all" class="view-chip" @if ($current === '') aria-current="true" @endif>Everything</a>
    @foreach ($views as $view)
        <a href="{{ $view->url() }}" class="view-chip" @if ($view->query === $current) aria-current="true" @endif>
            {{ $view->name }}@if ($view->is_default)<span class="sr-only"> (default)</span><x-icon name="star" class="view-default" />@endif
        </a>
    @endforeach
    <div class="dropdown">
        <button type="button" class="btn btn-ghost btn-sm" data-dropdown-toggle aria-haspopup="menu" aria-expanded="false"><x-icon name="plus" /> Save view</button>
        <div class="menu glass glass-strong menu-wide" role="menu">
            <form method="POST" action="{{ route($area.'.views.store') }}" class="menu-form">
                @csrf
                <input type="hidden" name="page" value="{{ $page }}">
                <input type="hidden" name="query" value="{{ $current }}">
                <label class="label" for="view-name-{{ $page }}">Save the current filters as</label>
                <input id="view-name-{{ $page }}" name="name" class="input" maxlength="60" required placeholder="e.g., My overdue cases">
                <label class="check"><input type="checkbox" name="is_default" value="1"> Open this view by default</label>
                <button class="btn btn-primary btn-sm">Save view</button>
            </form>
            @if ($views->isNotEmpty())
                <div class="menu-sep"></div>
                @foreach ($views as $view)
                    <div class="menu-row">
                        <span class="menu-row-name">{{ $view->name }}</span>
                        <form method="POST" action="{{ route($area.'.views.default', $view->id) }}">@csrf @method('PUT')
                            <button class="btn btn-ghost btn-icon btn-sm" title="{{ $view->is_default ? 'Stop opening by default' : 'Open by default' }}" aria-pressed="{{ $view->is_default ? 'true' : 'false' }}"><x-icon name="star" /><span class="sr-only">{{ $view->is_default ? 'Stop opening '.$view->name.' by default' : 'Open '.$view->name.' by default' }}</span></button>
                        </form>
                        <form method="POST" action="{{ route($area.'.views.destroy', $view->id) }}">@csrf @method('DELETE')
                            <button class="btn btn-ghost btn-icon btn-sm" title="Delete view"><x-icon name="trash" /><span class="sr-only">Delete {{ $view->name }}</span></button>
                        </form>
                    </div>
                @endforeach
            @endif
        </div>
    </div>
</div>

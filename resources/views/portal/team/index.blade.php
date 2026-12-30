@php $active = $members->where('is_active', true)->count(); @endphp
<x-layouts.portal title="Team">
    <div class="page-header">
        <div>
            <h1>Team</h1>
            <p>People at {{ $company->name }} who can use the Client Portal · {{ $active }} of {{ $company->max_users }} active {{ str('user')->plural($company->max_users) }}</p>
        </div>
    </div>

    @include('portal.team._list')
</x-layouts.portal>

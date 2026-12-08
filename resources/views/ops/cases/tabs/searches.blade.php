<section class="card">
    @foreach ($order->searches as $search)
        @php $outcome = $search->isCompleted() ? $reports->outcome($search->load('results', 'product.resultFields')) : null; @endphp
        <div class="search-row">
            <div>
                <a href="{{ route('ops.cases.search', [$order, $search->id]) }}"><strong>{{ $search->product->name }}</strong></a>
                <div class="meta">
                    {{ $search->assignee ? 'Assigned to '.$search->assignee->name : 'Unassigned' }}
                    @if ($search->completer) · completed by {{ $search->completer->name }} {{ $search->completed_at?->appDate() }}@endif
                    @if ($search->product->turnaround_days) · target {{ $search->product->turnaround_days }} business days @endif
                    @if ($search->reopen_count) · reopened {{ $search->reopen_count }}× @endif
                </div>
            </div>
            <span>@if ($outcome)<span class="{{ $outcome['flag'] ? 'flag' : 'small muted' }}">@if ($outcome['flag'])<x-icon name="flag" class="icon" /> @endif{{ $outcome['label'] }}</span>@endif</span>
            <x-status-badge :status="$search->status" />
            <a href="{{ route('ops.cases.search', [$order, $search->id]) }}" class="btn btn-sm">{{ $search->isCompleted() ? 'View' : 'Open' }} <x-icon name="chevron-right" /></a>
        </div>
    @endforeach
</section>

@can('cases.manage')
    @php $addErrors = $errors->getBag('addSearches'); $removeErrors = $errors->getBag('removeSearch'); @endphp
    <details class="card details-card mt-2" id="change-searches" @if ($addErrors->any() || $removeErrors->any()) open @endif>
        <summary><span><x-icon name="plus" class="icon" /> Add or remove searches</span><span class="small muted">Allowed at any status · reason required</span></summary>
        <div class="card-body stack">
            <form method="POST" action="{{ route('ops.cases.searches.add', $order) }}#change-searches">
                @csrf
                @if ($addErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', array_unique($addErrors->all())) }}</span></div>@endif
                <div class="picker" data-picker>
                    <div class="picker-toolbar">
                        <label class="search-box picker-search"><span class="sr-only">Find a search</span><x-icon name="search" class="icon" /><input type="search" class="input" placeholder="Find a search to add…" data-picker-filter autocomplete="off"></label>
                        <span class="picker-count" data-picker-count aria-live="polite">0 selected</span>
                        <button type="button" class="btn btn-sm btn-ghost" data-picker-clear>Clear</button>
                    </div>
                    <p class="empty-note" data-picker-empty hidden>No searches match.</p>
                    @foreach ($addable as $category => $items)
                        <details class="picker-group" data-picker-group>
                            <summary><span>{{ config("screening.product_categories.$category") }}</span><span class="picker-group-meta"><span data-group-selected></span>{{ $items->count() }}</span></summary>
                            <div class="option-grid">
                                @foreach ($items as $product)
                                    <label class="option" data-option="{{ mb_strtolower($product->name) }}"><input type="checkbox" name="products[]" value="{{ $product->id }}" @checked(in_array($product->id, (array) old('products', [])))><span class="option-text"><span class="option-title">{{ $product->name }}</span></span></label>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>
                <x-field name="reason" label="Reason for adding" id="add-reason" required minlength="5" :value="$addErrors->any() ? old('reason') : null" hint="At least 5 characters. Recorded in the case history." />
                <div class="text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add to case</button></div>
            </form>
            @if ($order->searches->count() > 1)
                @if ($removeErrors->any())<div class="alert alert-danger" role="alert"><x-icon name="alert" /><span>{{ implode(' ', array_unique($removeErrors->all())) }}</span></div>@endif
                <form method="POST" action="{{ route('ops.cases.searches.remove', [$order, 0]) }}" class="row" data-remove-search>
                    @csrf @method('DELETE')
                    <x-field name="search_id" label="Remove a search" type="select" id="remove-search" required data-remove-target>
                        @foreach ($order->searches as $search)<option value="{{ $search->id }}" data-action="{{ route('ops.cases.searches.remove', [$order, $search->id]) }}">{{ $search->product->name }}</option>@endforeach
                    </x-field>
                    <x-field name="reason" label="Reason for removing" id="remove-reason" required minlength="5" />
                    <button type="submit" class="btn btn-danger btn-sm"><x-icon name="trash" /> Remove</button>
                </form>
            @else
                <p class="small muted mb-0">A case needs at least one search. To swap it, add the new search first, then remove this one.</p>
            @endif
        </div>
    </details>
@endcan

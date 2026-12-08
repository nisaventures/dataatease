<div class="stack">
    <p class="muted mt-0">The form Data At Ease staff complete for this search. A yes/no field marked as the record flag shows the red “record found” marker to the client and on reports.</p>
    <div class="card">
        <ul class="page-list">
            @foreach ($product->resultFields as $field)
                <li>
                    <span class="page-num">{{ $loop->iteration }}</span>
                    <div class="w-full">
                        <strong>{{ $field->label }}</strong>
                        <div class="xsmall muted">{{ config("screening.field_types.{$field->type}") }}@if ($field->is_required) · Required @endif @if ($field->is_record_flag) · <span class="flag"><x-icon name="flag" class="icon" /> Record flag</span>@endif @if ($field->options) · {{ implode(', ', $field->options) }}@endif</div>
                    </div>
                    <form method="POST" action="{{ route('ops.products.fields.move', [$product, $field]) }}" class="inline-form" data-no-loading>@csrf<input type="hidden" name="direction" value="up"><button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Move {{ $field->label }} up" @disabled($loop->first)><x-icon name="arrow-up" /></button></form>
                    <form method="POST" action="{{ route('ops.products.fields.move', [$product, $field]) }}" class="inline-form" data-no-loading>@csrf<input type="hidden" name="direction" value="down"><button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Move {{ $field->label }} down" @disabled($loop->last)><x-icon name="arrow-down" /></button></form>
                    <button type="button" class="btn btn-sm btn-ghost btn-icon" data-modal-open="field-{{ $field->id }}" aria-label="Edit {{ $field->label }}"><x-icon name="pencil" /></button>
                    <form method="POST" action="{{ route('ops.products.fields.destroy', [$product, $field]) }}" class="inline-form" data-confirm="Remove the field “{{ $field->label }}”?">@csrf @method('DELETE')<button type="submit" class="btn btn-sm btn-ghost btn-icon" aria-label="Remove {{ $field->label }}"><x-icon name="trash" /></button></form>
                </li>
            @endforeach
        </ul>
    </div>

    <form method="POST" action="{{ route('ops.products.fields.store', $product) }}" class="card">
        @csrf
        <div class="card-header"><h3>Add a field</h3></div>
        <div class="card-body">@include('ops.products._field-form', ['field' => new \App\Models\ProductResultField(['type' => 'text']), 'prefix' => 'new'])</div>
        <div class="card-footer text-right"><button type="submit" class="btn btn-primary"><x-icon name="plus" /> Add field</button></div>
    </form>

    @foreach ($product->resultFields as $field)
        <dialog class="modal" id="field-{{ $field->id }}" aria-labelledby="field-{{ $field->id }}-title">
            <form method="POST" action="{{ route('ops.products.fields.update', [$product, $field]) }}">
                @csrf @method('PUT')
                <div class="modal-header"><h3 id="field-{{ $field->id }}-title">Edit field</h3><button type="button" class="btn btn-ghost btn-icon" data-modal-close aria-label="Close"><x-icon name="x" /></button></div>
                <div class="modal-body">@include('ops.products._field-form', ['prefix' => 'f'.$field->id])</div>
                <div class="modal-footer"><button type="button" class="btn" data-modal-close>Cancel</button><button type="submit" class="btn btn-primary">Save field</button></div>
            </form>
        </dialog>
    @endforeach
</div>

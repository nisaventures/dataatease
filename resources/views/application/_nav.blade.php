<div class="row-between mt-3 form-nav">
    @if ($previous)
        <a href="{{ $ctx->route('page', ['page' => $previous->key]) }}" class="btn btn-lg"><x-icon name="chevron-right" class="icon flip" /> Back</a>
    @else
        <span></span>
    @endif
    <button type="submit" class="btn btn-primary btn-lg">{{ $label ?? 'Save and continue' }} <x-icon name="chevron-right" /></button>
</div>

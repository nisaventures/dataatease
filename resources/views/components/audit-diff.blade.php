@props(['log'])
@php
    $old = $log->old_values ?? [];
    $new = $log->new_values ?? [];
    $fields = array_diff(array_unique(array_merge(array_keys($old), array_keys($new))), ['id', 'uuid', 'created_at', 'updated_at']);
    $show = fn ($v) => \Illuminate\Support\Str::limit(is_string($v) ? $v : json_encode($v), 80);
@endphp
<div class="diff">
    @foreach ($fields as $field)
        <div>{{ $field }}:
            @if (array_key_exists($field, $old))<del>{{ $show($old[$field]) }}</del>@endif
            @if (array_key_exists($field, $new))<ins>{{ $show($new[$field]) }}</ins>@endif
        </div>
    @endforeach
</div>

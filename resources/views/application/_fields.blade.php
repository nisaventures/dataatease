<div class="form-grid" data-address-group>
    @foreach ($schema->fields() as $key => $field)
        @include('application._field')
    @endforeach
</div>
<datalist id="us-states">
    @foreach (config('screening.us_states') as $code => $name)
        <option value="{{ $code }}">{{ $name }}</option>
    @endforeach
</datalist>

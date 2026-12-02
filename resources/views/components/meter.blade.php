@props(['value' => 0])
{{-- Small horizontal bar for a percentage (0–100). Width comes from a class (no inline styles, CSP). --}}
@php $step = (int) max(0, min(100, round(((float) $value) / 5) * 5)); @endphp
<span class="meter" aria-hidden="true"><span class="w-{{ $step }}"></span></span>

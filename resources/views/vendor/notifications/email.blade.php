<x-mail::message>
{{-- Greeting --}}
@if (! empty($greeting))
# {{ $greeting }}
@else
# Hello,
@endif

{{-- Intro Lines --}}
@foreach ($introLines as $line)
{{ $line }}

@endforeach

{{-- Action Button --}}
@isset($actionText)
<x-mail::button :url="$actionUrl" :color="$level === 'error' ? 'error' : 'primary'">
{{ $actionText }}
</x-mail::button>
@endisset

{{-- Outro Lines --}}
@foreach ($outroLines as $line)
{{ $line }}

@endforeach

{{-- Salutation: each line on its own line (Markdown hard breaks) --}}
{!! implode("  \n", array_map('e', explode("\n", $salutation ?: "Thank you,\nData At Ease"))) !!}

{{-- Subcopy --}}
@isset($actionText)
<x-slot:subcopy>
If the “{{ $actionText }}” button does not work, copy and paste this link into your web browser: <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>

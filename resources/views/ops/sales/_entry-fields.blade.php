{{-- Fields of one outreach entry. $p prefixes the ids; $c is the entry being edited (or null). --}}
@php $v = fn ($field) => $c?->{$field}; $mine = old('_form') === $p; @endphp
<input type="hidden" name="_form" value="{{ $p }}">
<div class="grid grid-2">
    <x-field name="person_name" label="Person Name" :id="$p.'person'" maxlength="255" autocomplete="off" :old="$mine" :value="$v('person_name')" />
    <x-field name="email" label="Email" :id="$p.'email'" type="email" maxlength="255" autocomplete="off" :old="$mine" :value="$v('email')" />
    <x-field name="phone" label="Phone" :id="$p.'phone'" type="tel" maxlength="40" autocomplete="off" :old="$mine" :value="$v('phone')" />
    <x-field name="link" label="Link" :id="$p.'link'" inputmode="url" spellcheck="false" maxlength="500" autocomplete="off" placeholder="Paste a LinkedIn or other web address" :old="$mine" :value="$v('link')" />
    <div class="span-2"><x-field name="note" label="Note" :id="$p.'note'" type="textarea" rows="2" maxlength="5000" :old="$mine" :value="$v('note')" placeholder="What happened, for example: Sent an introduction email; asked to call back in March." /></div>
</div>

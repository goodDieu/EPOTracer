@props(['etiquette' => null, 'courriel' => null])
@php($marque = \App\Support\Courriels\Courriel::marque())
@php($logo = \App\Support\Courriels\Courriel::logo($courriel))
<x-mail::layout>
{{-- En-tête : logo + EPOTracer + établissement --}}
<x-slot:header>
<x-mail::header :url="\App\Support\Courriels\Courriel::lien('/')" :logo="$logo" :marque="$marque" />
</x-slot:header>

@if ($etiquette)
<p class="etiquette"><span class="etiquette-texte">{{ $etiquette }}</span></p>

@endif
{!! $slot !!}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{!! $subcopy !!}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer :marque="$marque" />
</x-slot:footer>
</x-mail::layout>

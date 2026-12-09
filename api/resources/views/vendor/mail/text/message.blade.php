@props(['etiquette' => null, 'courriel' => null])
@php($marque = \App\Support\Courriels\Courriel::marque())
<x-mail::layout>
<x-slot:header>
<x-mail::header :url="\App\Support\Courriels\Courriel::lien('/')">
EPOTracer · {{ $marque['nom'] }}
</x-mail::header>
</x-slot:header>

@if ($etiquette)
[{{ $etiquette }}]

@endif
{{ $slot }}

@isset($subcopy)
<x-slot:subcopy>
<x-mail::subcopy>
{{ $subcopy }}
</x-mail::subcopy>
</x-slot:subcopy>
@endisset

<x-slot:footer>
<x-mail::footer>
--
{{ $marque['nom'] }}@if (! empty($marque['sigle'])) · {{ $marque['sigle'] }}@endif

{{ $marque['repondre'] ? 'Vous pouvez répondre à cet e-mail pour joindre l\'établissement.' : 'Message automatique, merci de ne pas y répondre.' }}
Gérer mes notifications par e-mail : {{ $marque['preferences'] }}
</x-mail::footer>
</x-slot:footer>
</x-mail::layout>

{{-- Gabarit commun de tous les e-mails EPOTracer (version HTML et version texte). --}}
<x-mail::message :etiquette="$etiquette ?? null" :courriel="$message ?? null">
# {{ $greeting ?? 'Bonjour,' }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ $salutation ?? 'L\'équipe EPOTracer' }}

@isset($actionText)
<x-slot:subcopy>
Le bouton « {{ $actionText }} » ne fonctionne pas ? Copiez ce lien dans votre navigateur : <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>

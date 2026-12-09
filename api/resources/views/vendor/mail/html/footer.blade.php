@props(['marque' => []])
<tr>
<td>
<table class="footer" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="content-cell" align="center">
<p class="footer-etablissement">{{ $marque['nom'] ?? 'EPOTracer' }}@if (! empty($marque['sigle'])) · {{ $marque['sigle'] }}@endif</p>
<p>{{ ! empty($marque['repondre']) ? 'Vous pouvez répondre à cet e-mail pour joindre l\'établissement.' : 'Message automatique, merci de ne pas y répondre.' }}</p>
<p><a href="{{ $marque['preferences'] ?? '#' }}">Gérer mes notifications par e-mail</a></p>
<p>EPOTracer · suivi des projets tutorés · © {{ date('Y') }}</p>
</td>
</tr>
</table>
</td>
</tr>

@props(['url', 'logo' => null, 'marque' => []])
<tr>
<td class="header">
<table class="header-inner" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<tr>
@if ($logo)
<td class="header-logo" width="72" valign="middle">
<a href="{{ $url }}" class="logo-lien"><img src="{{ $logo }}" width="56" height="44" alt="Logo {{ $marque['sigle'] ?? $marque['nom'] ?? '' }}" class="logo"></a>
</td>
@endif
<td class="header-titre" valign="middle">
<a href="{{ $url }}" class="marque">EPOTracer</a>
<span class="etablissement">{{ $marque['nom'] ?? '' }}</span>
</td>
</tr>
</table>
</td>
</tr>

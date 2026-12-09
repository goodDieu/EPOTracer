<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $f['titre'] }}</title>
<style>
  @page { margin: 1.6cm 1.8cm; }
  body { font-family: "DejaVu Serif", serif; font-size: 11.5pt; color: #111; line-height: 1.4; }
  table.entete { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
  table.entete td { vertical-align: top; text-align: center; font-weight: bold; font-size: 8.5pt; }
  .sep { font-weight: normal; letter-spacing: 1px; }
  .intitule { text-align: center; font-weight: bold; font-size: 14pt; margin: 14px 0 18px; }
  .champ { font-weight: bold; font-size: 13pt; text-align: justify; margin: 0 0 6px; }
  .resume { font-weight: bold; font-size: 13pt; margin: 14px 0 4px; }
  h2 { text-align: center; font-size: 13pt; margin: 14px 0 6px; }
  p { text-align: justify; margin: 0 0 6px; }
  ul { margin: 0 0 6px 18px; padding: 0; }
  li { margin: 0 0 3px; text-align: justify; }
  .rubrique { font-weight: bold; font-size: 13pt; margin: 14px 0 4px; }
</style>
</head>
<body>
<table class="entete">
  <tr>
    <td style="width: 46%">
      @foreach ($f['entete_gauche'] as $i => $ligne)
        @if ($i > 0)<div class="sep">------------</div>@endif
        <div>{{ $ligne }}</div>
      @endforeach
    </td>
    <td style="width: 20%">
      @if ($f['logo'])
        <img src="data:image/{{ str_ends_with($f['logo'], '.png') ? 'png' : 'jpeg' }};base64,{{ base64_encode((string) file_get_contents($f['logo'])) }}" style="width: 80px; height: 80px;" alt="">
      @endif
    </td>
    <td style="width: 34%">
      <div>{{ $f['entete_droite'][0] }}</div>
      <div class="sep">…………</div>
      <div>{{ $f['entete_droite'][1] }}</div>
      @if ($f['annee'])<div style="margin-top: 14px; font-size: 9.5pt;">{{ $f['annee'] }}</div>@endif
    </td>
  </tr>
</table>

<div class="intitule">{{ $f['intitule'] }}</div>

<p class="champ">Titre du projet : {{ $f['titre'] }}</p>
<p class="champ">Auteur (s) : {{ $f['auteurs'] }}</p>
<p class="champ">Type de projet : {{ $f['nature'] }}</p>

<div class="resume">Résumé succinct</div>
<h2>Description du projet</h2>
<p>{{ $f['description'] }}</p>
<h2>Objectif général</h2>
<p>{{ $f['objectif_general'] }}</p>
<h2>Objectifs spécifiques</h2>
<ul>@foreach ($f['objectifs_specifiques'] as $o)<li>{{ $o }}</li>@endforeach</ul>
<h2>Tâches à réaliser</h2>
<ul>@foreach ($f['taches'] as $t)<li>{{ $t }}</li>@endforeach</ul>

<div class="rubrique">Mots clés :</div>
<p>{{ $f['mots_cles'] }}</p>
<div class="rubrique">Niveau d’étude requis :</div>
<p>{{ $f['niveau_etude'] }}</p>
<div class="rubrique">Profil cherché (ou Filière concernée) :</div>
<p>{{ $f['profil'] }}</p>
<div class="rubrique">Bibliographies :</div>
@foreach ($f['bibliographies'] as $i => $b)
  <p>[{{ $i + 1 }}] {{ $b }}</p>
@endforeach
</body>
</html>

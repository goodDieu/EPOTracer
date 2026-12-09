<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Étiquettes</title>
<style>
  @page { margin: 1cm; }
  body { font-family: "DejaVu Sans", sans-serif; color: #111; }
  table.grille { width: 100%; border-collapse: separate; border-spacing: 8pt; }
  td.etiquette { width: 50%; border: 0.8pt solid #333; border-radius: 4pt; padding: 7pt; vertical-align: top; text-align: center; }
  .etab { font-size: 7pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #333; }
  .designation { font-size: 9.5pt; font-weight: bold; margin: 3pt 0; }
  .identifiant { font-size: 10pt; font-weight: bold; letter-spacing: 1pt; margin-top: 3pt; }
  .lieu { font-size: 7pt; color: #444; }
</style>
</head>
<body>
<table class="grille">
@foreach (array_chunk($etiquettes, 2) as $rangee)
  <tr>
  @foreach ($rangee as $e)
    <td class="etiquette">
      <div class="etab">{{ $etablissement }}</div>
      <div class="designation">{{ $e['designation'] }}</div>
      {!! $e['barres'] !!}
      <div class="identifiant">{{ $e['identifiant'] }}</div>
      <div class="lieu">{{ $e['lieu'] }}</div>
    </td>
  @endforeach
  @if (count($rangee) === 1)<td></td>@endif
  </tr>
@endforeach
</table>
</body>
</html>

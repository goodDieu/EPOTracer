<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>Étiquettes</title>
<style>
  @page { margin: 1cm; }
  body { font-family: "DejaVu Sans", sans-serif; color: #111; }
  table.grille { width: 100%; border-collapse: separate; border-spacing: 8pt; }
  td.etiquette { width: 50%; border: 0.8pt solid #333; border-radius: 4pt; padding: 6pt; vertical-align: middle; }
  table.contenu { width: 100%; border-collapse: collapse; }
  td.qr { width: 74pt; padding: 0 6pt 0 0; vertical-align: middle; }
  td.qr img { width: 72pt; height: 72pt; }
  td.infos { text-align: center; vertical-align: middle; padding: 0; }
  .etab { font-size: 6.5pt; text-transform: uppercase; letter-spacing: 0.5pt; color: #333; }
  .designation { font-size: 9pt; font-weight: bold; margin: 2pt 0 3pt; }
  .identifiant { font-size: 10pt; font-weight: bold; letter-spacing: 1pt; margin-top: 2pt; }
  .lieu { font-size: 6.5pt; color: #444; }
</style>
</head>
<body>
{{-- QR code (téléphone : ouvre la fiche du composant) + Code 128 (douchette) + identifiant lisible. --}}
<table class="grille">
@foreach (array_chunk($etiquettes, 2) as $rangee)
  <tr>
  @foreach ($rangee as $e)
    <td class="etiquette">
      <table class="contenu"><tr>
        <td class="qr"><img src="{{ $e['qr'] }}" alt="QR code {{ $e['identifiant'] }}"></td>
        <td class="infos">
          <div class="etab">{{ $etablissement }}</div>
          <div class="designation">{{ $e['designation'] }}</div>
          {!! $e['barres'] !!}
          <div class="identifiant">{{ $e['identifiant'] }}</div>
          <div class="lieu">{{ $e['lieu'] }}</div>
        </td>
      </tr></table>
    </td>
  @endforeach
  @if (count($rangee) === 1)<td></td>@endif
  </tr>
@endforeach
</table>
</body>
</html>

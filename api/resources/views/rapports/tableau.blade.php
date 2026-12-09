<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<title>{{ $titre }}</title>
<style>
  @page { margin: 1.3cm 1.2cm 1.4cm; }
  body { font-family: "DejaVu Sans", sans-serif; font-size: 8pt; color: #1d2733; }
  table.entete { width: 100%; border-collapse: collapse; margin-bottom: 10pt; border-bottom: 1.5pt solid #13584b; }
  table.entete td { vertical-align: middle; padding-bottom: 6pt; }
  .etab { font-size: 11pt; font-weight: bold; color: #13584b; }
  .pays { font-size: 7.5pt; color: #555; text-transform: uppercase; letter-spacing: 0.5pt; }
  h1 { font-size: 13pt; margin: 4pt 0 2pt; }
  .meta { font-size: 7.5pt; color: #666; }
  table.donnees { width: 100%; border-collapse: collapse; }
  table.donnees th { background: #13584b; color: #fff; text-align: left; padding: 4pt; font-size: 7.5pt; }
  table.donnees td { border-bottom: 0.4pt solid #d5dbe3; padding: 3.5pt 4pt; vertical-align: top; }
  table.donnees tr:nth-child(even) td { background: #f4f6fa; }
  .vide { text-align: center; color: #777; padding: 16pt; }
</style>
</head>
<body>
<table class="entete">
  <tr>
    @if ($logo)<td style="width: 56pt"><img src="{{ $logo }}" style="height: 44pt" alt=""></td>@endif
    <td>
      <div class="etab">{{ $etablissement }}</div>
      @if ($pays)<div class="pays">{{ $pays }}</div>@endif
    </td>
    <td style="text-align: right">
      <h1>{{ $titre }}</h1>
      <div class="meta">Édité le {{ $date }} · {{ count($lignes) }} ligne(s){{ $tronque ? ' (aperçu limité : utilisez Excel pour la totalité)' : '' }}</div>
    </td>
  </tr>
</table>
<table class="donnees">
  <thead><tr>@foreach ($entetes as $e)<th>{{ $e }}</th>@endforeach</tr></thead>
  <tbody>
  @forelse ($lignes as $ligne)
    <tr>@foreach ($ligne as $v)<td>{{ is_float($v) ? number_format($v, 2, ',', ' ') : (is_int($v) ? number_format($v, 0, ',', ' ') : $v) }}</td>@endforeach</tr>
  @empty
    <tr><td class="vide" colspan="{{ count($entetes) }}">Aucune donnée dans votre périmètre.</td></tr>
  @endforelse
  </tbody>
</table>
</body>
</html>

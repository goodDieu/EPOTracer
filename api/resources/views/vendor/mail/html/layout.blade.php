<!DOCTYPE html PUBLIC "-//W3C//DTD XHTML 1.0 Transitional//EN" "http://www.w3.org/TR/xhtml1/DTD/xhtml1-transitional.dtd">
<html xmlns="http://www.w3.org/1999/xhtml" lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
<title>EPOTracer</title>
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta http-equiv="Content-Type" content="text/html; charset=UTF-8" />
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<style>
@media only screen and (max-width: 600px) {
.inner-body, .footer, .header-inner { width: 100% !important; }
.content-cell { padding: 24px 20px !important; }
.header { padding: 20px 12px !important; }
}

@media only screen and (max-width: 500px) {
.button { display: block !important; text-align: center !important; }
.button-cellule { width: 100% !important; }
}

/* Mode sombre des messageries qui le prennent en charge (Apple Mail, Outlook récent…). */
@media (prefers-color-scheme: dark) {
body, .wrapper, .body { background-color: #101923 !important; }
.inner-body { background-color: #17232e !important; border-color: #344650 !important; }
h1, .marque { color: #edf3f5 !important; }
p, td, .etablissement { color: #becbd2 !important; }
.inner-body a:not(.button) { color: #8fd3bb !important; }
.footer p, .footer a { color: #a7b5be !important; }
.subcopy { border-top-color: #344650 !important; }
.etiquette-texte { background-color: #1d3836 !important; color: #d2f2e4 !important; }
.logo { background-color: #ffffff !important; }
}
</style>
{!! $head ?? '' !!}
</head>
<body>

<table class="wrapper" width="100%" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td align="center">
<table class="content" width="100%" cellpadding="0" cellspacing="0" role="presentation">
{!! $header ?? '' !!}

<!-- Email Body -->
<tr>
<td class="body" width="100%" cellpadding="0" cellspacing="0" style="border: hidden !important;">
<table class="inner-body" align="center" width="570" cellpadding="0" cellspacing="0" role="presentation">
<!-- Body content -->
<tr>
<td class="content-cell">
{!! Illuminate\Mail\Markdown::parse($slot) !!}

{!! $subcopy ?? '' !!}
</td>
</tr>
</table>
</td>
</tr>

{!! $footer ?? '' !!}
</table>
</td>
</tr>
</table>
</body>
</html>

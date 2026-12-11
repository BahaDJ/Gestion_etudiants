<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />
<meta name="description" content="{{ config('scolarite.etablissement.plateforme') }} — {{ config('scolarite.etablissement.nom') }}" />
<meta name="theme-color" content="#0b2231" />

<title>
    {{ filled($title ?? null) ? $title.' · '.config('scolarite.etablissement.plateforme') : config('scolarite.etablissement.plateforme') }}
</title>

<link rel="icon" href="/favicon.ico" sizes="any">
<link rel="apple-touch-icon" href="/apple-touch-icon.png">

@fonts

@vite(['resources/css/app.css', 'resources/js/app.js'])
@fluxAppearance

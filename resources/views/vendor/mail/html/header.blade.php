@props(['url'])
{{-- Bandeau institutionnel : logo officiel (texte blanc, fond bleu nuit) ; le texte alternatif reste lisible si les images sont bloquées. --}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">
<img src="{{ asset('images/etablissement/logo-fst-sidi-bouzid-horizontal.png') }}" class="logo" width="340" alt="{{ config('scolarite.etablissement.nom') }}">
</a>
<p class="header-plateforme">{{ config('scolarite.etablissement.plateforme') }} · Service de la scolarité</p>
</td>
</tr>

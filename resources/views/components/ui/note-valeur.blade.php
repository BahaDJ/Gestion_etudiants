@props(['valeur'])

@php
    $nombre = (float) $valeur;
    $seuil = (float) config('scolarite.admission.seuil');
@endphp

<span {{ $attributes->class(['tabular font-medium', 'text-success' => $nombre >= $seuil, 'text-danger' => $nombre < $seuil]) }}>{{ number_format($nombre, 2, ',', ' ') }}</span>

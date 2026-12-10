@props(['src' => null, 'nom' => '', 'alt' => '', 'type' => 'profil', 'taille' => 'moyenne'])
@php
    $mots = preg_split('/\s+/u', trim($nom), -1, PREG_SPLIT_NO_EMPTY);
    $initiales = $mots ? mb_strtoupper(mb_substr($mots[0], 0, 1).(count($mots) > 1 ? mb_substr(end($mots), 0, 1) : '')) : 'B';
@endphp
<span {{ $attributes->class(['identite-image', 'identite-image--'.$type, 'identite-image--'.$taille]) }}>
    <span class="identite-initiales" role="img" aria-hidden="{{ $src ? 'true' : 'false' }}" aria-label="{{ $alt ?: $nom }}">{{ $initiales }}</span>
    @if($src)
        <img src="{{ $src }}" alt="{{ $alt ?: $nom }}" class="image-identite-source" width="96" height="96" decoding="async" referrerpolicy="no-referrer">
    @endif
</span>

@extends('layouts.app')
@section('title', 'Attestation de participation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <p class="auth-eyebrow">Mon espace bénévole</p>
    <h1>Attestation de participation</h1>
    @php
        $benevole = $engagement->benevole ?? auth()->user()->benevole;
        $compte = $benevole?->compte;
        $mission = $engagement->offre?->mission;
        $participation = $engagement->participation;
    @endphp
    <article class="panel" id="attestation">
        <h2>Benevolt — Attestation de participation bénévole</h2>
        <p>Nous attestons que <strong>{{ $compte?->prenom }} {{ $compte?->nom }}</strong> a participé à la mission :</p>
        <p><strong>« {{ $mission?->titre }} »</strong> proposée par l’association <strong>{{ $mission?->association?->nom }}</strong>.</p>
        <ul>
            @if ($participation?->debuteffectif)<li>Début effectif de la participation : {{ $participation->debuteffectif->format('d/m/Y') }}</li>@endif
            @if ($participation?->date_validation)<li>Participation validée par l’association le {{ $participation->date_validation->format('d/m/Y') }}</li>@endif
            @if ($participation?->date_accomplie)<li>Mission déclarée accomplie le {{ $participation->date_accomplie->format('d/m/Y') }}</li>@endif
            @if ($engagement->offre?->creneau)<li>Créneau : @include('partials.date-creneau', ['creneau' => $engagement->offre->creneau])</li>@endif
        </ul>
        <p class="muted">Édité le {{ now()->format('d/m/Y') }}.</p>
    </article>
    <p>
        <button type="button" class="btn btn-primary" onclick="window.print()">Imprimer l’attestation</button>
        <a class="btn btn-outline" href="{{ route('benevole.engagements') }}">Retour à mes engagements</a>
    </p>
</section>
@endsection

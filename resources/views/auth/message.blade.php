@extends('layouts.app')

@section('title', $titre . ' — Benevolt')

@section('content')
    <section class="auth-page" aria-labelledby="message-titre">
        <h1 id="message-titre">{{ $titre }}</h1>

        <div class="panel auth-panel">
            <p role="status">{{ $texte }}</p>

            @if ($connexion ?? false)
                <a href="{{ route('login') }}" class="btn btn-primary">Me connecter</a>
            @else
                <a href="{{ route('missions.index') }}" class="btn btn-primary">Découvrir les missions</a>
            @endif
        </div>
    </section>
@endsection

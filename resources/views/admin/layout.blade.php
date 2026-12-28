@extends('layouts.app')
@section('title', 'Administration - Benevolt')
@section('styles')
    <link rel="stylesheet" href="{{ asset('css/admin.css') }}">
@endsection
@section('content')
<div class="admin-shell">
    <aside class="admin-sidebar" aria-label="Administration Benevolt">
        <a class="admin-brand" href="{{ route('admin.accueil') }}">Espace équipe <span>Benevolt</span></a>
        <p class="admin-service">{{ auth()->user()->administrateur->service }}</p>
        <nav class="admin-menu" aria-label="Rubriques de l’administration">
            <a href="{{ route('admin.accueil') }}" @class(['is-current' => request()->routeIs('admin.accueil')]) @if(request()->routeIs('admin.accueil')) aria-current="page" @endif>Vue d’ensemble</a>
            @foreach ([
                'statistiques' => ['admin.statistiques', 'Statistiques'],
                'benevoles' => ['admin.benevoles.index', 'Bénévoles'],
                'associations' => ['admin.associations.index', 'Associations'],
                'missions' => ['admin.missions.index', 'Modération des annonces'],
                'candidatures' => ['admin.candidatures.index', 'Candidatures sensibles'],
                'juridique' => ['admin.juridique.index', 'Avis juridiques'],
                'abonnements' => ['admin.abonnements.index', 'Abonnements'],
                'parametres' => ['admin.parametres.edit', 'Validation des inscriptions'],
                'personnel' => ['admin.personnel.index', 'Accès du personnel'],
                'journal' => ['admin.journal', 'Historique des actions'],
            ] as $droit => [$route, $libelle])
                @if (auth()->user()->peutAdministrer($droit))
                    <a href="{{ route($route) }}" @class(['is-current' => request()->routeIs('admin.'.$droit, 'admin.'.$droit.'.*')]) @if(request()->routeIs('admin.'.$droit, 'admin.'.$droit.'.*')) aria-current="page" @endif>{{ $libelle }}</a>
                @endif
            @endforeach
        </nav>
        <p class="admin-sidebar-note">{{ auth()->user()->prenom }} {{ auth()->user()->nom }}<br>Vos actions sont enregistrées dans le suivi interne.</p>
    </aside>
    <div class="admin-main">
        <div class="admin-heading"><p class="auth-eyebrow">Personnel Benevolt</p><h1>@yield('admin-title')</h1><p class="muted">@yield('admin-description')</p></div>
        @if (session('status'))<div class="admin-notice" role="status">{{ session('status') }}</div>@endif
        @if (session('error'))<div class="admin-notice admin-notice-error" role="alert">{{ session('error') }}</div>@endif
        @if ($errors->any())
            <div class="admin-notice admin-notice-error" role="alert"><strong>Veuillez corriger les points suivants :</strong><ul>@foreach($errors->all() as $erreur)<li>{{ $erreur }}</li>@endforeach</ul></div>
        @endif
        @yield('admin-content')
    </div>
</div>
@endsection

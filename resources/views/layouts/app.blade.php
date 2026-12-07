<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <title>@yield('title', 'Benevolt')</title>
        <link rel="stylesheet" type="text/css" href="{{ asset('css/app.css') }}"/>
    </head>
    <body>
        <header class="site-header">
            <div class="container">
                <a href="{{ url('/') }}" class="brand" aria-label="Benevolt accueil">benevolt</a>

                <nav class="nav" aria-label="Navigation principale">
                    <a href="{{ url('/') }}">Accueil</a>
                    <a href="{{ url('/missions') }}">Missions</a>
                    <a href="{{ auth()->check() ? route('association.dashboard') : route('login', ['espace' => 'association']) }}">Espace Asso</a>

                    @hasSection('nav-actions')
                        @yield('nav-actions')
                    @else
                        @auth
                            <a href="{{ route('dashboard') }}" class="btn btn-outline">Mon tableau de bord</a>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary">Déconnexion</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-outline">Connexion</a>
                            <a href="{{ route('inscription') }}" class="btn btn-primary">Devenir bénévole</a>
                            <a href="{{ route('association.register') }}" class="btn btn-outline">Inscrire mon association</a>
                        @endauth
                    @endif
                </nav>
            </div>
        </header>

        <main class="site-main">
            <div class="container">
                @yield('content')
            </div>
        </main>

        <footer class="site-footer">
            <div class="container site-footer-inner">
                <p>© {{ date('Y') }} Benevolt</p>
                <p class="muted">Connecter bénévoles et associations.</p>
            </div>
        </footer>
    </body>
</html>

<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta http-equiv="X-UA-Compatible" content="IE=edge">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        <meta name="description" content="@yield('description', 'Benevolt met en relation les bénévoles et les associations : trouvez une mission près de chez vous ou à distance.')">
        <title>@yield('title', 'Benevolt')</title>
        <link rel="stylesheet" type="text/css" href="{{ asset('css/app.css') }}"/>
        <link rel="stylesheet" href="{{ asset('css/medias.css') }}">
        <link rel="stylesheet" href="{{ asset('css/profil.css') }}">
        <link rel="stylesheet" href="{{ asset('css/accessibilite.css') }}">
        <script src="{{ asset('js/medias.js') }}" defer></script>
        @yield('styles')
    </head>
    <body>
        <a class="lien-evitement" href="#contenu">Aller au contenu</a>
        <header class="site-header">
            <div class="container">
                <a href="{{ url('/') }}" class="brand" aria-label="Benevolt accueil">benevolt</a>

                <nav class="nav" aria-label="Navigation principale">
                    <a href="{{ url('/') }}">Accueil</a>
                    <a href="{{ url('/missions') }}">Missions</a>

                    @hasSection('nav-actions')
                        @yield('nav-actions')
                    @else
                        @auth
                            @include('partials.compte-connecte')
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="btn btn-primary">Déconnexion</button>
                            </form>
                        @else
                            <a href="{{ route('login') }}" class="btn btn-primary">Se connecter</a>
                        @endauth
                    @endif
                </nav>
            </div>
        </header>

        <main class="site-main" id="contenu" tabindex="-1">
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

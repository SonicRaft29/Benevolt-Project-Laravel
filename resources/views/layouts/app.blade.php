<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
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
                    <a href="#">Espace Asso</a>

                    @hasSection('nav-actions')
                        @yield('nav-actions')
                    @else
                        <a href="#" class="btn btn-outline">Connexion</a>
                        <a href="#" class="btn btn-primary">Inscription</a>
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

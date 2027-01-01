{{-- Page autonome : elle doit s'afficher même si la base de données ou la session est indisponible. --}}
<!DOCTYPE html>
<html lang="fr">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="robots" content="noindex">
        <title>{{ $titre }} — Benevolt</title>
        <link rel="stylesheet" href="{{ asset('css/app.css') }}">
        <link rel="stylesheet" href="{{ asset('css/accessibilite.css') }}">
    </head>
    <body>
        <header class="site-header"><div class="container"><a href="{{ url('/') }}" class="brand" aria-label="Benevolt accueil">benevolt</a></div></header>
        <main class="site-main">
            <div class="container">
                <section class="dashboard-page">
                    <p class="auth-eyebrow">Erreur {{ $code }}</p>
                    <h1>{{ $titre }}</h1>
                    <p>{{ $texte }}</p>
                    <p>
                        <a class="btn btn-primary" href="{{ url('/missions') }}">Voir les missions</a>
                        <a class="btn btn-outline" href="{{ url('/') }}">Retour à l’accueil</a>
                    </p>
                </section>
            </div>
        </main>
    </body>
</html>

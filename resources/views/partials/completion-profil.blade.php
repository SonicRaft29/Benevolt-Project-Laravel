<aside class="panel profil-completion" aria-labelledby="completion-titre">
    <h2 id="completion-titre">Votre profil est complété à {{ $completion['pourcentage'] }} %</h2>
    <progress max="100" value="{{ $completion['pourcentage'] }}" aria-label="Complétion du profil">{{ $completion['pourcentage'] }} %</progress>
    @if ($completion['manquants'])
        <p class="muted">Vous pouvez encore le compléter. Ces informations restent facultatives.</p>
        <ul>
            @foreach ($completion['manquants'] as $critere)
                <li><a href="{{ route('benevole.profil') }}#{{ $critere['ancre'] }}">{{ $critere['libelle'] }}</a></li>
            @endforeach
        </ul>
    @else
        <p>Votre profil est complet. Pensez à tenir vos disponibilités à jour.</p>
    @endif
</aside>

<article class="panel mission-lieux" id="localites">
    @if ($mission->modalitepresence === 'DISTANCE')
        <h3>Mission à distance</h3>
        <p class="muted">Cette mission se réalise depuis chez vous.</p>
    @else
        <h3>Choisir un lieu</h3>
        @if ($localites->isNotEmpty())
            <nav class="mission-lieux-choix" aria-label="Lieux proposés pour cette mission">
                @foreach ($localites as $lieu)
                    <a href="{{ route('missions.show', ['mission' => $mission->idmission, 'lieu' => $lieu->idlieu]) }}#localites"
                       class="btn mission-lieu {{ (int) $lieuChoisi === (int) $lieu->idlieu ? 'btn-primary' : 'btn-outline' }}"
                       @if ((int) $lieuChoisi === (int) $lieu->idlieu) aria-current="location" @endif>
                        <strong>{{ $lieu->ville }}</strong>
                        <span>{{ $lieu->rue ? $lieu->rue.' · ' : '' }}{{ $lieu->codepostal }}</span>
                    </a>
                @endforeach
            </nav>
        @else
            <p class="muted">Aucun lieu n’est proposé pour le moment. L’association doit préciser les lieux de cette mission.</p>
        @endif
    @endif

    @if ($mission->modalitepresence === 'DISTANCE' || $lieuChoisi)
        @if ($lieuSelectionne)
            <div class="mission-lieu-selectionne">
                <h4>Lieu sélectionné : {{ $lieuSelectionne->ville }}</h4>
                <p>{{ $lieuSelectionne->rue }} {{ $lieuSelectionne->codepostal }} {{ $lieuSelectionne->ville }}</p>
            </div>
        @endif
        @if ($mission->nature === 'PONCTUELLE')
            <h4>Créneaux et places restantes</h4>
            <ul class="mission-creneaux">
                @forelse ($offresChoisies as $offre)
                    @php
                        $places = $offre->placesRestantes();
                        $termine = $offre->creneau->fin_creneau->isPast();
                        $commence = ! $offre->creneau->debut_creneau->isFuture();
                        $inscrit = in_array($offre->idoffremission, $offresInscrit);
                    @endphp
                    <li class="mission-creneau" data-offre="{{ $offre->idoffremission }}">
                        <div>
                            <strong class="mission-creneau-date">@include('partials.date-creneau', ['creneau' => $offre->creneau])</strong>
                            @if ($termine)
                                <p class="mission-places mission-places--termine">Créneau terminé</p>
                            @elseif ($places === null)
                                <p class="muted">Nombre de places non précisé</p>
                            @elseif ($places === 0)
                                <p class="mission-places mission-places--complet">Complet · 0 place restante</p>
                            @else
                                <p class="mission-places">{{ $places }} {{ $places > 1 ? 'places restantes' : 'place restante' }}</p>
                            @endif
                        </div>
                        <div class="mission-creneau-actions">
                            @if ($inscrit)
                                @php($engagementInscrit = $engagementsInscrits->get($offre->idoffremission))
                                <span class="mission-tag">Vous êtes inscrit(e)</span>
                                @include('partials.actions-engagement', ['engagement' => $engagementInscrit, 'retour' => 'mission'])
                                @php($conversationInscrite = $engagementInscrit && $engagementInscrit->relationLoaded('conversation') ? $engagementInscrit->conversation : null)
                                @if ($conversationInscrite)<a class="btn btn-outline" href="{{ route('benevole.engagements.conversation', $engagementInscrit) }}">Voir la conversation</a>@endif
                            @elseif (in_array($offre->idoffremission, $offresCandidate))
                                <span class="mission-tag">Candidature envoyée</span>
                            @elseif ($mission->inscriptiondirecte && $commence && ! $termine)
                                <span class="muted">Créneau en cours · inscriptions closes</span>
                            @elseif ($mission->inscriptiondirecte && ! $commence && $places !== null && $places > 0)
                                @if ($benevole)
                                    <form method="POST" action="{{ route('missions.inscrire', $mission->idmission) }}">
                                        @csrf
                                        <input type="hidden" name="offre" value="{{ $offre->idoffremission }}">
                                        @if ($lieuChoisi)<input type="hidden" name="lieu" value="{{ $lieuChoisi }}">@endif
                                        <button type="submit" class="btn btn-primary">M’inscrire</button>
                                    </form>
                                @elseif (! auth()->check())
                                    <a class="btn btn-outline" href="{{ route('login') }}">Me connecter pour m’inscrire</a>
                                @else
                                    <p class="muted">Un compte bénévole actif est nécessaire pour s’inscrire.</p>
                                @endif
                            @endif
                        </div>
                    </li>
                @empty
                    <li class="muted">Aucun créneau n’est encore proposé{{ $lieuChoisi ? ' pour ce lieu' : '' }}.</li>
                @endforelse
            </ul>
            @if ($offresChoisies->isNotEmpty())
                <p class="muted">Les places sont actualisées à chaque affichage. Une place peut être réservée par un autre bénévole entre-temps.</p>
            @endif
        @else
            <h4>Mission régulière</h4>
            <p class="muted">Pas de créneau précis : cette mission se déroule {{ $mission->frequence ? 'selon la fréquence suivante : '.$mission->frequence : 'sur la durée indiquée' }}.</p>
        @endif
    @elseif ($localites->isNotEmpty())
        <p class="muted">Sélectionnez un lieu pour afficher ses créneaux et ses places restantes.</p>
    @endif
</article>

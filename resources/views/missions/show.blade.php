@if ($mission->inscriptiondirecte && $mission->offres->whereNotNull('idcreneau')->isNotEmpty())
    <div class="panel" style="margin-top: 1.5rem;">
        <h2>Créneaux disponibles (inscription directe)</h2>
        <ul style="list-style: none; padding: 0; display: flex; flex-direction: column; gap: 0.75rem;">
            @foreach ($mission->offres->whereNotNull('idcreneau') as $offre)
                <li style="display: flex; justify-content: space-between; align-items: center; padding: 0.75rem; border: 1px solid #e5e7eb; border-radius: 8px;">
                    <div>
                        <strong>
                            Le {{ $offre->creneau->debut_creneau->format('d/m/Y') }}
                            de {{ $offre->creneau->debut_creneau->format('H:i') }}
                            à {{ $offre->creneau->fin_creneau->format('H:i') }}
                        </strong>
                        @if ($offre->lieu)
                            <p class="muted" style="margin: 0.2rem 0 0;">
                                {{ $offre->lieu->rue }}, {{ $offre->lieu->codepostal }} {{ $offre->lieu->ville }}
                            </p>
                        @endif
                    </div>
                    <span class="mission-tag">{{ $offre->capacite }} places</span>
                </li>
            @endforeach
        </ul>
    </div>
@endif
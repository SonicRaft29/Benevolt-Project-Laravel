@if ($engagement->peutSeDesinscrire() || $engagement->peutRetirerCandidature())
    @php($inscription = $engagement->peutSeDesinscrire())
    <details class="retrait-confirmation">
        <summary class="btn btn-outline">{{ $inscription ? 'Me désinscrire' : 'Retirer ma candidature' }}</summary>
        <p>{{ $inscription ? 'Votre inscription sera annulée et votre place redeviendra disponible.' : 'Votre candidature sera retirée. La conversation sera archivée et ses messages seront conservés.' }}</p>
        <form method="POST" action="{{ route($inscription ? 'benevole.engagements.desinscrire' : 'benevole.engagements.retirer', $engagement) }}">
            @csrf
            <input type="hidden" name="confirmation" value="1">
            <input type="hidden" name="retour" value="{{ $retour ?? 'engagements' }}">
            <button type="submit" class="btn btn-primary">{{ $inscription ? 'Confirmer ma désinscription' : 'Archiver la conversation et retirer ma candidature' }}</button>
        </form>
    </details>
@endif

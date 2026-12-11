@extends('admin.layout')
@section('admin-title', 'Candidatures sensibles')
@section('admin-description', 'Instruction des candidatures aux missions sensibles (sujet III.2) : avis juridique (décision + date seules), puis retenue et transmission à l’association, ou refus notifié au bénévole.')
@section('admin-content')
<section class="admin-card">
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    @error('decision')<p class="field-error" role="alert">{{ $message }}</p>@enderror
    <div class="admin-table-wrap"><table class="admin-table"><thead><tr><th>Candidat</th><th>Mission sensible</th><th>Structure</th><th>Instruction</th><th>Avis juridique</th><th>Transmission</th><th>Décision</th></tr></thead><tbody>
    @forelse($candidatures as $candidature)
        @php
            $engagement = $candidature->engagement;
            $mission = $engagement?->offre?->mission;
            $compteB = $engagement?->benevole?->compte;
            $candidat = $compteB ? $compteB->prenom.' '.$compteB->nom : 'Bénévole #'.$engagement?->idbenevole;
            $transmise = $candidature->estTransmise();
        @endphp
        <tr>
            <td>{{ $candidat }}@if($candidature->message_initial)<br><small class="admin-muted">« {{ \Illuminate\Support\Str::limit($candidature->message_initial, 120) }} »</small>@endif</td>
            <td>{{ $mission?->titre }}</td>
            <td>{{ $mission?->association?->nom }}</td>
            <td>{{ $candidature->etat_instruction ?? '—' }} · {{ $candidature->statut }}</td>
            <td>{{ $candidature->avis_juridique ? $candidature->avis_juridique.' le '.$candidature->date_avis_juridique?->format('d/m/Y') : 'En attente' }}</td>
            <td>{{ $transmise ? 'Transmise le '.$candidature->date_transmise?->format('d/m/Y à H:i') : 'Non transmise' }}</td>
            <td>
                @if(auth()->user()->peutAdministrer('juridique'))
                    <form method="POST" action="{{ route('admin.candidatures.instruction', $candidature) }}" style="display:inline">@csrf
                        <button type="submit" name="decision" value="AVIS_FAVORABLE" class="btn btn-outline">Avis favorable</button>
                        <button type="submit" name="decision" value="AVIS_DEFAVORABLE" class="btn btn-outline">Avis défavorable</button>
                    </form>
                @endif
                @if(auth()->user()->peutAdministrer('candidatures'))
                    <form method="POST" action="{{ route('admin.candidatures.instruction', $candidature) }}" style="display:inline">@csrf
                        <button type="submit" name="decision" value="RETENIR_TRANSMETTRE" class="btn btn-primary" @disabled($transmise)>Retenir et transmettre</button>
                        <button type="submit" name="decision" value="REFUSER" class="btn btn-outline" @disabled(in_array($candidature->statut, ['ARCHIVEE','REFUSEE']))>Refuser</button>
                    </form>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="7" class="admin-empty">Aucune candidature sensible en attente.</td></tr>
    @endforelse
    </tbody></table></div>
    {{ $candidatures->links('admin.partials.pagination') }}
</section>
@endsection

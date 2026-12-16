@extends('layouts.app')
@section('title', 'Ma conversation — Benevolt')
@section('content')
<section class="communaute-page engagements-page">
    <h1>Ma conversation</h1><h2>{{ $engagement->offre?->mission?->titre }}</h2>
    @if (session('status'))<p class="auth-status" role="status">{{ session('status') }}</p>@endif
    @if ($conversation->archivee)<p class="profil-visibilite">Conversation archivée. Les messages sont conservés dans votre historique.</p>@endif
    @include('partials.actions-engagement')
    @include('partials.fil-messages')
    @if (! $conversation->archivee)
        <form method="POST" action="{{ route('benevole.engagements.conversation.messages', $engagement) }}" class="panel">
            @csrf
            <div class="field">
                <label for="message">Répondre à l’association</label>
                <textarea id="message" name="message" rows="4" maxlength="2000" required>{{ old('message') }}</textarea>
                @error('message')<p class="field-error" role="alert">{{ $message }}</p>@enderror
            </div>
            <button type="submit" class="btn btn-primary">Envoyer mon message</button>
        </form>
        <form method="POST" action="{{ route('benevole.engagements.conversation.archiver', $engagement) }}" class="panel" onsubmit="return confirm('Archiver cette conversation ? Les messages seront conservés et l’association en sera informée.');">
            @csrf
            <button type="submit" class="btn btn-outline">Archiver la conversation</button>
        </form>
    @endif
    <a class="btn btn-outline" href="{{ route('benevole.engagements') }}">Retour à mes engagements</a>
</section>
@endsection

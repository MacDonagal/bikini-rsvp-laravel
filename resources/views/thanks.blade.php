@extends('layouts.base')
@section('content')
<section class="hero cartoon-card thanks">
  <div class="badge">🫧 MESSAGE REÇU !</div>
  <h1>{{ $edited ? 'Réponse mise à jour !' : 'Ta réponse est enregistrée !' }}</h1>
  <div class="celebration">🎉 🧽 🍍 🫧 🎉</div>
  <p class="lead">
    Le registre du Crabe Croustillant a bien été mis à jour.
    Merci pour ta réponse !
  </p>

  @if($edit_token)
  <div class="edit-link-box">
    <h2>✏️ Besoin de changer quelque chose ?</h2>
    <p>Garde ce lien : il permet de modifier ta réponse à tout moment (personnes, allergies, présence).
      Ce téléphone s'en souviendra aussi.</p>
    <div class="copy-row">
      <input id="edit-link" class="copy-input" readonly value="{{ $site_url }}/reponse/{{ $edit_token }}" aria-label="Ton lien de modification">
      <button class="admin-btn" type="button" data-copy="#edit-link">Copier</button>
    </div>
    <a class="cta" href="/reponse/{{ $edit_token }}">Modifier ma réponse</a>
  </div>
  @endif

  <div class="thanks-actions">
    <a class="cta mega" href="/evenement.ics">📅 Ajouter à mon agenda</a>
    <a class="cta secondary" href="/">Retour à Bikini Bottom</a>
  </div>
</section>
@endsection

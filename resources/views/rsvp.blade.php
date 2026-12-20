@extends('layouts.base')
@php
  // Message d'erreur sous un champ, et attributs ARIA du champ en erreur.
  $error = fn ($name) => new \Illuminate\Support\HtmlString(isset($errors[$name])
      ? '<span class="field-error" id="error-'.e($name).'">'.e($errors[$name]).'</span>' : '');
  $invalid = fn ($name) => new \Illuminate\Support\HtmlString(isset($errors[$name])
      ? 'aria-invalid="true" aria-describedby="error-'.e($name).'"' : '');
  $submitLabel = ['edit' => 'Enregistrer les modifications 🍍', 'admin' => 'Ajouter cette réponse 🦀'][$mode] ?? 'Envoyer ma réponse 🍍';
@endphp
@section('content')
<section class="panel cartoon-card">
  @if($mode === 'admin')<a href="/admin" class="back wood-mini">← Retour au bureau</a>
  @else<a href="/" class="back wood-mini">← Retour à Bikini Bottom</a>@endif
  <div class="form-heading">
    <div class="badge">{{ ['edit' => 'MODIFIER MA RÉPONSE', 'admin' => '🦀 AJOUT PAR UN ORGANISATEUR'][$mode] ?? 'LE REGISTRE DU CRABE CROUSTILLANT' }}</div>
    <h1>{{ ['edit' => 'On met à jour ta réponse ?', 'admin' => "Ajouter la réponse d'un invité"][$mode] ?? 'Alors, tu plonges avec nous ?' }}</h1>
    <p class="form-meta">📅 {{ $event_date_label }}@if($location_is_set) · 📍 {{ $event_location }}@endif</p>
    @if($deadline_label)<p class="form-meta">⏰ Réponse souhaitée avant le {{ $deadline_label }}</p>@endif
  </div>

  @if($mode === 'admin')
  <p class="form-note">Pour un invité qui n'a pas accès au site : saisis sa réponse comme il te l'a donnée.
    Possible même si les inscriptions sont fermées. Tu obtiendras ensuite son lien personnel à lui transmettre.</p>
  @endif

  @if($existing_token)
  <p class="form-note">Tu as déjà répondu depuis ce téléphone. <a href="/reponse/{{ $existing_token }}">Modifier ma réponse</a> plutôt que d'en envoyer une nouvelle ?</p>
  @endif

  {{-- Police de Bikini Bottom : affichée par le serveur, ou par app.js dès le clic sur « Envoyer ». --}}
  <div class="police-alert" id="police-alert" role="alert" tabindex="-1" {{ empty($errors['police']) ? 'hidden' : '' }}>
    <span class="police-light" aria-hidden="true">🚨</span>
    <div>
      <strong class="police-title">Police de Bikini Bottom</strong>
      <p id="police-text" data-template="{{ $police_template }}">{{ $errors['police'] ?? $police_message }}</p>
    </div>
    <span class="police-light" aria-hidden="true">🚔</span>
  </div>

  @if($errors && empty($errors['police']))
  <div class="admin-error" role="alert" tabindex="-1" id="form-errors">
    <strong>Encore un petit détail…</strong>
    <ul>@foreach($errors as $text)<li>{{ $text }}</li>@endforeach</ul>
  </div>
  @endif

  <form method="post" action="{{ $form_action }}" class="rsvp-form" data-banned="{{ $banned_names }}" data-banned-labels="{{ json_encode($banned_labels) }}">
    {{-- Bouton par défaut : la touche Entrée envoie le formulaire au lieu de retirer une personne. --}}
    <button type="submit" class="sr-only" tabindex="-1" aria-hidden="true"></button>
    @csrf
    @if($submission_token)<input type="hidden" name="submission_token" value="{{ $submission_token }}">@endif

    <div class="grid-2">
      <label>Prénom
        <input name="first_name" id="first_name" value="{{ $state['first_name'] }}" required data-missing="Le prénom" maxlength="100" autocomplete="given-name" placeholder="Bob" {{ $invalid('first_name') }}>
        {{ $error('first_name') }}
      </label>
      <label>Nom
        <input name="last_name" id="last_name" value="{{ $state['last_name'] }}" required data-missing="Le nom" maxlength="100" autocomplete="family-name" placeholder="L'éponge" {{ $invalid('last_name') }}>
        {{ $error('last_name') }}
      </label>
    </div>

    <fieldset id="attending-field" {{ $invalid('attending') }}>
      <legend>01 · {{ $mode === 'admin' ? 'Présent ?' : 'Tu seras là ?' }}</legend>
      <div class="presence-choices">
        <label class="choice"><input type="radio" name="attending" value="yes" required @if($state['attending'] === 'yes') checked @endif>🧽 Oui, je suis prêt !</label>
        <label class="choice"><input type="radio" name="attending" value="no" required @if($state['attending'] === 'no') checked @endif>🐌 Je passe mon tour</label>
      </div>
      {{ $error('attending') }}
    </fieldset>

    <div id="attendance-details" class="attendance-details">
      <fieldset>
        <legend>02 · Qui vient ? 🍕</legend>
        <p class="form-hint">Une fiche par personne{{ $mode !== 'admin' ? ', toi compris' : '' }}. Coche ce qu'il faut éviter sur sa part de platine 🍕</p>
        {{ $error('guests') }}
        <div id="guest-list" class="guest-list" data-max="{{ $max_guests }}">
          @foreach($state['guests'] as $guest)
            @include('partials.guest-card', ['i' => $loop->index, 'guest' => $guest, 'number' => $loop->iteration])
          @endforeach
        </div>
        <button class="add-guest" type="submit" name="action" value="add" formnovalidate id="add-guest">＋ Ajouter une personne</button>
        <p id="guest-summary" class="form-hint guest-summary" aria-live="polite"></p>
      </fieldset>
    </div>

    <p id="absence-note" class="form-note" hidden>On pensera à toi ! Tu peux nous laisser un petit mot ci-dessous.</p>

    <label>Un petit mot ? <span class="required">(facultatif)</span>
      <textarea name="message" id="message" rows="3" maxlength="2000" placeholder="La mayonnaise est-elle un instrument ?" {{ $invalid('message') }}>{{ $state['message'] }}</textarea>
      {{ $error('message') }}
    </label>
    @if($mode !== 'admin')<p class="form-hint">Tes réponses sont réservées aux organisateurs pour préparer la fête.@if($mode === 'create') Tu pourras les modifier plus tard.@endif</p>@endif
    <button class="cta mega" type="submit" data-label="{{ $submitLabel }}">{{ $submitLabel }}</button>
  </form>

  {{-- Pop-up « champs obligatoires » : remplie et ouverte par app.js avant l'envoi. --}}
  <dialog id="missing-dialog" class="missing-dialog cartoon-card" aria-labelledby="missing-title" aria-describedby="missing-text">
    <p class="missing-emoji" aria-hidden="true">🦀</p>
    <h2 id="missing-title">Holà, moussaillon&nbsp;!</h2>
    <p id="missing-text">{{ $mode === 'admin' ? 'Il manque encore quelques infos pour enregistrer cette réponse' : "Il manque encore quelques infos avant d'envoyer ta bouteille à la mer" }}&nbsp;:</p>
    <ul id="missing-list"></ul>
    <form method="dialog"><button class="cta" type="submit" autofocus>OK, je complète 🍍</button></form>
  </dialog>

  <template id="guest-template">@include('partials.guest-card', ['i' => '__i__', 'guest' => ['name' => '', 'child' => false, 'diets' => [], 'note' => ''], 'number' => '__n__'])</template>
</section>
@endsection

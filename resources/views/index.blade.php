@extends('layouts.base')
@section('content')
<section class="character-stage stage-top" aria-label="Personnages">
  @foreach([['bob', 'Bob', 'eponge', 'BOB', 'Je suis prêt !'], ['patrick', 'Patrick', 'etoile', 'PATRICK', 'On peut manger ?']] as [$slug, $name, $mascot, $plate, $say])
  @if($loop->last)
  <button class="stage-sign" type="button" aria-label="Écouter l’annonce de Bikini Bottom">
    <span class="rope rope-left" aria-hidden="true"></span><span class="rope rope-right" aria-hidden="true"></span>
    <strong>BIKINI BOTTOM</strong>
    <span class="sign-ribbon">🎈 30 ans de bulles 🎈</span>
    <span class="sign-sub">Les voisins ont un mot pour toi…</span>
  </button>

  @endif
  @php($image = $hasAsset("characters/{$slug}.png"))
  <button class="character-slot png-slot {{ $slug }}-slot @if($image) has-character-image @endif" id="{{ $slug }}-easteregg" type="button"
          aria-label="{{ $name }} : une petite surprise">
    <span id="{{ $slug }}-placeholder" class="character-placeholder" @if($image) hidden @endif>
      <img class="mascot" src="{{ $asset("mascots/{$mascot}.svg") }}" alt="" width="200" height="270">
      <span class="name-plate">{{ $plate }}</span>
      <small class="say-bubble">{{ $say }}</small>
    </span>
    @if($image)<img id="{{ $slug }}-image" src="{{ $asset("characters/{$slug}.png") }}" alt="{{ $name }}" decoding="async" data-fallback="{{ $slug }}-placeholder" data-container="{{ $slug }}-easteregg">@endif
  </button>
  @endforeach
  @php($gary = $hasAsset('characters/gary.png'))
  <button id="gary-easteregg" class="gary-slot stage-gary @if($gary) has-character-image @endif" type="button" aria-label="Gary : une petite surprise">
    <span id="gary-placeholder" class="gary-placeholder" @if($gary) hidden @endif><img class="mascot" src="{{ $asset('mascots/escargot.svg') }}" alt="" width="220" height="170"></span>
    <small class="say-bubble gary-bubble" aria-hidden="true">Miaou !</small>
    @if($gary)<img id="gary-image" src="{{ $asset('characters/gary.png') }}" alt="Gary" decoding="async" data-fallback="gary-placeholder" data-container="gary-easteregg">@endif
  </button>
  <span class="stage-bubbles" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span>
</section>

<div class="quick-rsvp">
  <p>📅 {{ $event_date_label }}</p>
  @if($edit_token)<a class="cta" href="/reponse/{{ $edit_token }}">✏️ Modifier ma réponse</a>
  @elseif($closed)<p>🔒 Les inscriptions sont fermées.</p>
  @else<a class="cta" href="/rsvp">Je donne ma réponse →</a>@endif
</div>

<section class="hero cartoon-card">
  <div class="hero-grid">
    <div>
      <h1>
        <span class="small-title">Plonge avec nous pour</span>
        {{ $event_title }}
      </h1>

      <p class="lead">
        Le Crabe Croustillant ouvre exceptionnellement ses portes pour une soirée
        complètement zinzin sous l'océan. Bulles, musique et bonne humeur obligatoires.
      </p>

      <div class="countdown-frame">
        <div class="countdown-label">⏳ Avant la grande plongée</div>
        <button id="countdown" class="countdown-secret" type="button" title="Une surprise du narrateur">La fête approche !</button>
      </div>

      @if($edit_token)
      <div class="hero-actions">
        <a class="cta mega" href="/reponse/{{ $edit_token }}">✏️ Modifier ma réponse</a>
        <p class="hero-note">Tu as déjà répondu depuis ce téléphone. Merci !</p>
      </div>
      @elseif($closed)
      <p class="hero-note">🔒 Les inscriptions sont fermées. Un souci ? Écris-nous sur Messenger.</p>
      @else
      <div class="hero-actions">
        <a class="cta mega" href="/rsvp">Je donne ma réponse →</a>
        @if($deadline_label)<p class="hero-note">⏰ Avant le {{ $deadline_label }}</p>@endif
      </div>
      @endif
    </div>

    @php($logo = $hasAsset('branding/logo.png'))
    <aside class="logo-card invite-column" aria-label="Carton d'invitation">
      <figure id="logo-placeholder" class="invite-card" @if($logo) hidden @endif>
        <span class="invite-ribbon">💌 Tu es invité·e !</span>
        <img class="invite-photo" src="{{ $asset('photos/hotes.webp') }}"
             alt="Cyril et Coraline en version dessin animé, en selfie à Bikini Bottom"
             width="1448" height="1086" decoding="async" fetchpriority="high">
        <figcaption class="invite-sticker">30 ans de bulles !</figcaption>
      </figure>

      @if($logo)<img
        id="event-logo"
        class="event-logo"
        src="{{ $asset('branding/logo.png') }}"
        alt="Logo de l'événement"
        decoding="async" data-fallback="logo-placeholder"
      >@endif
    </aside>
  </div>
</section>

<section class="info-grid">
  <article class="parchment">
    <span class="big-icon"><img src="{{ $asset('icons/quand.svg') }}" alt="" width="64" height="64"></span>
    <h2>Quand ?</h2>
    <p id="event-date" class="date-secret" role="button" tabindex="0" title="Une surprise sonore !" data-date="{{ $event_date }}" data-timezone="{{ $event_timezone }}">{{ $event_date_label }}</p>
    <div class="card-links">
      <a class="mini-link" href="/evenement.ics">＋ Agenda (iPhone, Outlook)</a>
      <a class="mini-link" href="{{ $google_calendar_url }}" target="_blank" rel="noopener">＋ Google Agenda</a>
    </div>
  </article>

  <article class="parchment">
    <span class="big-icon"><img src="{{ $asset('icons/ou.svg') }}" alt="" width="64" height="64"></span>
    <h2>Où ?</h2>
    <p>{{ $event_location }}</p>
    @if($maps_url)
    <div class="card-links">
      <a class="mini-link" href="{{ $maps_url }}" target="_blank" rel="noopener">🗺️ Ouvrir l'itinéraire</a>
    </div>
    @endif
  </article>

  <article class="parchment">
    <span class="big-icon"><img src="{{ $asset('icons/tenue.svg') }}" alt="" width="64" height="64"></span>
    <h2>Tenue</h2>
    <p>{{ $event_dress_code }}</p>
    @if(collect($guide)->contains('key', 'dress'))<div class="card-links"><a class="mini-link" href="#guide-title">Idées de tenue ↓</a></div>@endif
  </article>

  <article class="parchment">
    <span class="big-icon"><img src="{{ $asset('icons/menu.svg') }}" alt="" width="64" height="64"></span>
    <h2>Au menu</h2>
    <p>Des platines de pizza à partager pour tout le monde ! Indique les allergies et régimes de
      chaque personne : on commande les platines en conséquence.</p>
  </article>
</section>


<div id="easter-toast" class="easter-toast" role="status" aria-live="polite">
  <div class="toast-avatar" id="toast-avatar"><img src="{{ $asset('mascots/etoile.svg') }}" alt=""></div>
  <div>
    <strong id="toast-name">Patrick</strong>
    <p id="toast-text"></p>
  </div>
</div>


<section class="krusty-board">
  <h2>🍔 Ordres du capitaine</h2>
  <div class="rules">
    <div><span>1</span> Viens avec ta bonne humeur.</div>
    <div><span>2</span> Confirme ta présence (et modifie-la si besoin).</div>
    <div><span>3</span> Viens déguisé·e façon Bikini Bottom.</div>
    <div><span>4</span> Prépare-toi à faire la fête sous l'océan.</div>
  </div>
</section>

@if($guide)
<section class="guide" aria-labelledby="guide-title">
  <h2 id="guide-title" class="guide-title">📜 Le guide du voyageur</h2>
  <div class="guide-grid">
    @foreach($guide as $block)
    <article class="guide-card guide-{{ $block['key'] }}">
      <h3><span class="guide-icon" aria-hidden="true">{{ $block['icon'] }}</span> {{ $block['title'] }}</h3>
      <div class="guide-text">{{ $block['html'] }}</div>
      @if($block['key'] === 'access' && $maps_url)<a class="mini-link" href="{{ $maps_url }}" target="_blank" rel="noopener">🗺️ Ouvrir l'itinéraire</a>@endif
    </article>
    @endforeach
  </div>
</section>
@endif

<div class="chum-dock">
  <button id="fred-easteregg" class="fred-secret" type="button" aria-label="Fred, un poisson qui passait par là">
    <span class="fred-fish" aria-hidden="true">🐟</span><span class="fred-leg" aria-hidden="true">🦵</span>
  </button>
  <button id="chum-toggle" class="chum-secret" type="button">
    <img class="chum-icon" src="{{ $asset('mascots/plancton.svg') }}" alt=""> Ne surtout pas cliquer ici
  </button>
</div>
@endsection

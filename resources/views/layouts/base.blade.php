<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="theme-color" content="#00a6c7">
  <meta name="robots" content="noindex, nofollow">
  <title>{{ $event_title ?: 'Bikini RSVP' }}</title>
  {{-- Aperçu du lien dans Messenger / WhatsApp --}}
  <meta name="description" content="{{ $event_date_label }}@if($location_is_set) · {{ $event_location }}@endif. Réponds à l'invitation en deux minutes !">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="fr_BE">
  <meta property="og:title" content="🍍 {{ $event_title }}">
  <meta property="og:description" content="{{ $event_date_label }}@if($location_is_set) · {{ $event_location }}@endif. Réponds à l'invitation en deux minutes !">
  <meta property="og:url" content="{{ $site_url }}/">
  @if($og_image)<meta property="og:image" content="{{ $og_image }}">
  <meta property="og:image:width" content="1200">
  <meta property="og:image:height" content="630">
  <meta name="twitter:card" content="summary_large_image">@endif
  <link rel="icon" href="{{ $asset('icons/ou.svg') }}" type="image/svg+xml">
  @foreach(['style', 'refinements', 'wood-theme', 'form-theme', 'button-theme', 'v4', 'bikini'] as $sheet)
  <link rel="stylesheet" href="{{ $asset("css/{$sheet}.css") }}">
  @endforeach
</head>
<body data-version="{{ $version }}" data-sfx="{{ $sfx }}">
  <a class="skip-link" href="#main-content">Aller au contenu</a>
  <!-- Bikini RSVP build {{ $version }} (Laravel) -->
  <div class="ocean-bg" aria-hidden="true">
    <div class="flower flower-a">✿</div>
    <div class="flower flower-b">✿</div>
    <div class="flower flower-c">✿</div>

    <div class="bubbles">
      <span></span><span></span><span></span><span></span><span></span>
      <span></span><span></span><span></span><span></span><span></span>
    </div>

    <div class="seafloor">
      <span class="coral coral-1">♨</span>
      <span class="coral coral-2">♨</span>
      <span class="coral coral-3">♨</span>
      <span class="star star-1">★</span>
      <span class="star star-2">★</span>
      <span class="shell shell-1">◖</span>
      <span class="shell shell-2">◗</span>
    </div>
  </div>

  <header class="topbar">
    <a href="/" class="brand">🍍 Bikini RSVP</a>

    @if($hasAsset('audio/bikini-party.mp3'))
    <button id="music-toggle" class="music-toggle" type="button" aria-pressed="false">🎵 Activer la musique</button>
    <audio id="bg-music" loop preload="none" src="{{ $asset('audio/bikini-party.mp3') }}"></audio>
    @endif
  </header>

  <main id="main-content" class="page-shell">
    @yield('content')
  </main>

  <footer class="site-footer">Fait avec des bulles et beaucoup de bonne humeur. 🍍</footer>
  <script defer src="{{ $asset('js/asset-display.js') }}"></script>
  <script defer src="{{ $asset('js/app.js') }}"></script>
</body>
</html>

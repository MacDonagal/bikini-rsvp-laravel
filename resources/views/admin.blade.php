@extends('layouts.base')
@php
  $flashAt = fn ($where) => $flash && ($flash['where'] ?? null) === $where;
  $s = fn ($n) => $n > 1 ? 's' : '';
  $localTime = fn ($value, $format = 'd/m/Y H:i') => \App\Support\Event::localTime($value, $format);
@endphp
@section('content')
<section class="admin-shell">
  <div class="admin-header cartoon-card">
    <div class="admin-identity">
      <div class="badge">🦀 ADMINISTRATION</div>
      <h1 class="admin-title">Bureau de M. Krabs</h1>
      <p class="admin-meta">
        <span class="admin-whoami">👤 Connecté·e : <strong>{{ $admin_user }}</strong>{{ $is_owner ? ' · admin principal' : '' }}</span>
        <span class="admin-version" title="Numéro de version du site (voir CHANGELOG.md)">🍍 Version du site : <strong>{{ $version }}</strong></span>
      </p>
    </div>

    <div class="admin-actions">
      <a class="admin-btn primary" href="/admin/ajouter"><span class="btn-icon" aria-hidden="true">+</span> Ajouter une réponse</a>
      <div class="admin-actions-row">
        <a class="admin-btn" href="/admin/export-personnes.csv">📥 CSV personnes</a>
        <a class="admin-btn" href="/admin/export.csv">📥 CSV foyers</a>
      </div>
      <form method="post" action="/admin/logout" class="admin-logout">
        @csrf
        <button class="admin-link" type="submit">🚪 Se déconnecter</button>
      </form>
    </div>
  </div>

  <div class="registrations-bar @if($closed) is-closed @endif">
    <div>
      <strong>{{ $closed ? '🔒 Inscriptions fermées' : '🟢 Inscriptions ouvertes' }}</strong>
      <span>
        @if($deadline_passed)Date limite dépassée ({{ $deadline_label }}).
        @elseif($deadline_label)Fermeture automatique le {{ $deadline_label }}.
        @else Aucune date limite : fermeture manuelle ci-contre.@endif
      </span>
    </div>
    @unless($deadline_passed)
    <form method="post" action="/admin/inscriptions">
      @csrf
      <input type="hidden" name="closed" value="{{ $manually_closed ? '0' : '1' }}">
      <button class="admin-btn @unless($manually_closed) danger @endunless" type="submit"
              @unless($manually_closed) data-confirm="Fermer les inscriptions ? Les invités ne pourront plus répondre ni modifier leur réponse." @endunless>
        {{ $manually_closed ? '🔓 Rouvrir' : '🔒 Fermer les inscriptions' }}
      </button>
    </form>
    @endunless
  </div>

  @if($flash && empty($flash['where']))
  @include('partials.flash')
  @endif

  <div class="stats-grid">
    <article class="stat-card">
      <span>📋 Réponses</span>
      <strong>{{ $stats['responses'] }}</strong>
      <small>{{ $stats['present'] }} présent{{ $s($stats['present']) }} · {{ $stats['absent'] }} absent{{ $s($stats['absent']) }}</small>
    </article>
    <article class="stat-card">
      <span>🧽 Invités</span>
      <strong>{{ $stats['guests'] }}</strong>
      <small>{{ $stats['adults'] }} adultes · {{ $stats['children'] }} enfants</small>
    </article>
    <article class="stat-card warning">
      <span>⚠️ Avec restrictions</span>
      <strong>{{ $stats['restrictions'] }}</strong>
      <small>personnes</small>
    </article>
    <article class="stat-card">
      <span>🍕 Platines estimées</span>
      <strong>{{ $stats['platters'] }}</strong>
      <small>1 platine ≈ {{ $platter_people }} personnes</small>
    </article>
  </div>

  <section class="admin-table-card pizza-card">
    <h2>🍕 Commande des platines</h2>
    <p class="muted">Personnes présentes regroupées par régime. Une platine nourrit environ
      {{ $platter_people }} personnes, un enfant compte pour une demi-part.
      Le total est arrondi à la platine supérieure ; la colonne « Part de platine » aide à
      répartir les régimes spéciaux avec le restaurant. Le régime vegan inclut le végétarien.</p>
    @if($groups)
    <p class="platter-total">À commander : <strong>{{ $stats['platters'] }} platine{{ $s($stats['platters']) }}</strong>
      pour {{ $stats['guests'] }} personne{{ $s($stats['guests']) }}</p>
    <div class="table-wrap">
      <table class="admin-table pizza-table">
        <thead><tr><th scope="col">Régime</th><th scope="col">Personnes</th><th scope="col">Part de platine</th><th scope="col">Qui</th></tr></thead>
        <tbody>
          @foreach($groups as $g)
          <tr class="@unless($g['plain']) diet-row @endunless">
            <td><strong>{{ $g['label'] }}</strong></td>
            <td>{{ $g['people'] }}<span class="mobile-unit"> pers.</span>@if($g['children']) <small class="muted">({{ $g['adults'] }} A · {{ $g['children'] }} E)</small>@endif</td>
            <td><strong>≈ {{ $g['share_label'] }}</strong></td>
            <td class="names-cell">@if($g['plain'])<details><summary>Voir les {{ $g['people'] }} noms</summary>{{ implode(', ', $g['names']) }}</details>@else{{ implode(', ', $g['names']) }}@endif</td>
          </tr>
          @endforeach
        </tbody>
      </table>
    </div>
    @if($notes)
    <h3>📝 Précisions à vérifier</h3>
    <ul class="notes-list">@foreach($notes as [$name, $note])<li><strong>{{ $name }}</strong> : {{ $note }}</li>@endforeach</ul>
    @endif
    @else
    <p class="empty-state">Personne n'a encore confirmé sa présence 🫧</p>
    @endif
  </section>

  <section class="admin-table-card replies-card" id="reponses">
    <h2 class="replies-title">📋 Réponses <small class="muted">({{ count($rows) }}@if(count($rows) !== $stats['responses']) sur {{ $stats['responses'] }}@endif)</small></h2>
    <form method="get" action="/admin" class="admin-filters">
      <input aria-label="Rechercher un invité" name="q" value="{{ $q }}" placeholder="🔍 Rechercher un invité…">
      <select aria-label="Filtrer les réponses" name="status">
        @foreach(['all' => 'Tous', 'present' => 'Présents', 'absent' => 'Absents', 'restrictions' => 'Avec restrictions'] as $value => $label)
        <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
        @endforeach
      </select>
      <button class="admin-btn" type="submit">Filtrer</button>
    </form>

    <div class="reply-list">
      @forelse($rows as $item)
      @php($r = $item['rsvp'])
      <article class="reply-card @unless($r->attending) is-absent @endunless">
        <header>
          <div>
            <strong class="reply-name">{{ $r->first_name }} {{ $r->last_name }}</strong>
            @if($r->attending)<span class="pill yes">Présent · {{ $r->adults + $r->children }}</span>@else<span class="pill no">Absent</span>@endif
          </div>
          <small class="muted">Répondu le {{ $localTime($r->created_at) }}@if($item['meta']->updated_at) · modifié le {{ $localTime($item['meta']->updated_at) }}@endif</small>
        </header>

        @if($r->attending)
        <ul class="reply-guests">
          @forelse($item['guests'] as $g)
            <li>
              <span>{{ $g->name }}@if($g->is_child) <small class="muted">(enfant)</small>@endif</span>
              <span class="tags">
                @foreach($diet_labels as $key => $label)@if($g->{$key})<span class="tag alert">{{ $label }}</span>@endif @endforeach
                @if($g->note)<span class="tag">{{ $g->note }}</span>@endif
              </span>
            </li>
          @empty
            <li><span>{{ $r->adults }} adulte(s) · {{ $r->children }} enfant(s) <small class="muted">(réponse sans détail par personne)</small></span>
              <span class="tags">
                @foreach($diet_labels as $key => $label)@if(in_array($key, \App\Support\RsvpForm::HOUSEHOLD_DIETS, true) && $r->{$key})<span class="tag alert">{{ $label }}</span>@endif @endforeach
                @if($r->other_allergies)<span class="tag">{{ $r->other_allergies }}</span>@endif
              </span>
            </li>
          @endforelse
        </ul>
        @endif

        @if($r->message)<p class="message-cell">💬 {{ $r->message }}</p>@endif

        <footer class="reply-actions">
          <input id="link-{{ $r->id }}" class="sr-only" readonly tabindex="-1" aria-hidden="true" value="{{ $site_url }}/reponse/{{ $item['meta']->edit_token }}">
          <button class="admin-btn small" type="button" data-copy="#link-{{ $r->id }}" title="Lien personnel de modification, à renvoyer à l'invité">🔗 Copier le lien</button>
          <form method="post" action="/admin/reponses/{{ $r->id }}/supprimer">
            @csrf
            <button class="admin-btn danger small" type="submit" data-confirm="Supprimer définitivement la réponse de {{ $r->first_name }} {{ $r->last_name }} ?">🗑️ Supprimer</button>
          </form>
        </footer>
      </article>
      @empty
      <p class="empty-state">Aucune réponse trouvée 🫧</p>
      @endforelse
    </div>
  </section>

  <section class="admin-settings" id="reglages" aria-labelledby="reglages-title">
    <h2 id="reglages-title" class="admin-section-title">⚙️ Réglages</h2>
  <div class="registrations-bar telegram-bar settings-bar @unless($telegram_configured) is-off @endunless">
    <div>
      <strong>{{ $telegram_configured ? '🔔 Notifications Telegram activées' : '🔕 Notifications Telegram non configurées' }}</strong>
      <span>{{ $telegram_configured ? 'Un message à chaque réponse ou modification.' : 'Renseigne TELEGRAM_BOT_TOKEN et TELEGRAM_CHAT_ID dans .env (voir README).' }}</span>
    </div>
    <form method="post" action="/admin/telegram-test">
      @csrf
      <button class="admin-btn" type="submit">🧪 Envoyer un message de test</button>
    </form>
  </div>
  @if($flashAt('telegram'))
  @include('partials.flash')
  @endif
  <section class="admin-table-card infos-card" id="infos">
    <details @if(! $guide_texts['access'] || $flashAt('infos')) open @endif>
      <summary><h2>📝 Infos pratiques (accueil)</h2></summary>
      @if($flashAt('infos'))
      @include('partials.flash')
      @endif
      <p class="muted">Affichées sur l'accueil dans « Le guide du voyageur ». Une ligne vide sépare les paragraphes,
        une ligne qui commence par « - » devient une puce, les liens sont cliquables. Un bloc vide est masqué.</p>
      <form method="post" action="/admin/infos" class="infos-form">
        @csrf
        @foreach($guide_fields as [$key, $title, $icon, $help])
        <label>{{ $icon }} {{ $title }}
          <small>{{ $help }}</small>
          <textarea name="{{ $key }}" rows="6" maxlength="{{ $text_limit }}">{{ $guide_texts[$key] }}</textarea>
        </label>
        @endforeach
        <button class="admin-btn" type="submit">💾 Enregistrer les infos</button>
      </form>
    </details>
  </section>
  <section class="admin-table-card infos-card team-card" id="equipe">
    <details @if(($is_owner && $team->isEmpty()) || $flashAt('equipe')) open @endif>
      <summary><h2>👥 Équipe d'organisation</h2></summary>
      @if($flashAt('equipe'))
      @include('partials.flash')
      @endif
      <ul class="team-list">
        <li><span><strong>{{ $owner_name }}</strong> <span class="tag">admin principal</span></span> <small class="muted">défini dans .env</small></li>
        @foreach($team as $member)
        <li>
          <span><strong>{{ $member->username }}</strong> <small class="muted">ajouté·e le {{ $localTime($member->created_at, 'd/m/Y') }}</small></span>
          @if($is_owner)
          <form method="post" action="/admin/equipe/{{ $member->id }}/supprimer">
            @csrf
            <button class="admin-btn danger" type="submit" data-confirm="Retirer l'accès de « {{ $member->username }} » à l'administration ?">🗑️ Retirer</button>
          </form>
          @endif
        </li>
        @endforeach
      </ul>
      @if($is_owner)
      <p class="muted">Chaque co-organisateur a son propre identifiant et voit tout le bureau (réponses, exports, infos).
        Seul l'admin principal gère l'équipe. Un nom déjà présent : son mot de passe est remplacé.</p>
      <form method="post" action="/admin/equipe" class="team-form">
        @csrf
        <label>Nom d'utilisateur
          <input name="username" required maxlength="{{ $admin_name_max }}" autocomplete="off" autocapitalize="none" spellcheck="false" placeholder="mollye">
        </label>
        <label>Mot de passe
          <input type="password" name="password" required minlength="{{ $admin_password_min }}" autocomplete="new-password" placeholder="{{ $admin_password_min }} caractères minimum">
        </label>
        <button class="admin-btn" type="submit"><span class="btn-icon" aria-hidden="true">+</span> Ajouter / changer le mot de passe</button>
      </form>
      @else
      <p class="muted">Pour ajouter quelqu'un ou changer ton mot de passe, demande à l'admin principal.</p>
      @endif
    </details>
  </section>
  </section>
</section>
@endsection

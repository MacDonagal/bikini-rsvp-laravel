@extends('layouts.base')
@section('content')
<section class="admin-login cartoon-card">
  <div class="badge">🔐 ZONE RÉSERVÉE</div>
  <h1 class="admin-title">Bureau de M. Krabs</h1>
  <p class="lead">Connexion administrateur Bikini RSVP.</p>

  @if($error)
  <div class="admin-error" role="alert">{{ $error }}</div>
  @endif

  <form method="post" action="/admin/login" class="admin-login-form">
    @csrf
    <label>Utilisateur
      <input name="username" autocomplete="username" autocapitalize="none" spellcheck="false" required>
    </label>
    <label>Mot de passe
      <input type="password" name="password" autocomplete="current-password" required>
    </label>
    <button class="cta mega" type="submit">🔑 Entrer dans le bureau</button>
  </form>
</section>
@endsection

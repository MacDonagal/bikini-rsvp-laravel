@extends('layouts.base')
@section('content')
<section class="panel cartoon-card closed-panel">
  <a href="/" class="back wood-mini">← Retour à Bikini Bottom</a>
  <div class="form-heading">
    <div class="badge">🔒 REGISTRE FERMÉ</div>
    <h1>Les inscriptions sont fermées</h1>
    <p>Le Crabe Croustillant a bouclé sa liste. Un changement de dernière minute ?
      Contacte directement les organisateurs sur Messenger.</p>
  </div>

  @if($state)
  <div class="reply-recap">
    <h2>Ta réponse</h2>
    <p><strong>{{ $state['first_name'] }} {{ $state['last_name'] }}</strong> ·
      {{ $state['attending'] === 'yes' ? '🎉 Présent' : '😢 Absent' }}</p>
    @if($state['attending'] === 'yes')
    <ul>
      @foreach($state['guests'] as $guest)
      <li>{{ implode(' · ', array_filter([
        $guest['name'].($guest['child'] ? ' (enfant)' : ''),
        ...array_values(array_intersect_key($diet_labels, array_flip($guest['diets']))),
        $guest['note'],
      ], fn ($part) => $part !== '')) }}</li>
      @endforeach
    </ul>
    @endif
  </div>
  @elseif($edit_token)
  <p><a class="cta" href="/reponse/{{ $edit_token }}">Revoir ma réponse</a></p>
  @endif
</section>
@endsection

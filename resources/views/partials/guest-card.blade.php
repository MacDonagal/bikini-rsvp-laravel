{{-- Une fiche par personne. $i = "__i__" pour le modèle cloné par JavaScript. --}}
<div class="guest-card" data-guest>
  <div class="guest-card-head">
    <span class="guest-number" data-guest-number>{{ $number }}</span>
    <label class="guest-name">
      <span class="sr-only" data-guest-label>Prénom de la personne {{ $number }}</span>
      <input name="guest-{{ $i }}-name" value="{{ $guest['name'] }}" maxlength="60" autocomplete="off"
             placeholder="{{ $number === 1 && $mode !== 'admin' ? 'Ton prénom' : 'Prénom' }}" {{ $invalid("guest-{$i}-name") }}>
    </label>
    <button class="guest-remove" type="submit" name="action" value="remove-{{ $i }}" formnovalidate
            data-guest-remove aria-label="Retirer cette personne">✕</button>
  </div>
  {{ $error("guest-{$i}-name") }}
  <div class="kind-switch" role="radiogroup" aria-label="Âge">
    <label class="kind"><input type="radio" name="guest-{{ $i }}-kind" value="adult" @unless($guest['child']) checked @endunless>Adulte</label>
    <label class="kind"><input type="radio" name="guest-{{ $i }}-kind" value="child" @if($guest['child']) checked @endif>Enfant</label>
  </div>
  <div class="diet-chips">
    @foreach($diets as [$key, $label, $icon])
    <label class="chip"><input type="checkbox" name="guest-{{ $i }}-{{ $key }}" @if(in_array($key, $guest['diets'], true)) checked @endif><span>{{ $icon }} {{ $label }}</span></label>
    @endforeach
  </div>
  <details class="guest-note" @if($guest['note'] !== '' || isset($errors["guest-{$i}-note"])) open @endif>
    <summary>Autre allergie ou précision</summary>
    <textarea name="guest-{{ $i }}-note" rows="2" maxlength="300" placeholder="Ex. : allergie aux crustacés, pas de piquant…" {{ $invalid("guest-{$i}-note") }}>{{ $guest['note'] }}</textarea>
  </details>
  {{ $error("guest-{$i}-note") }}
</div>

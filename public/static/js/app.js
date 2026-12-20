// Chaque bloc « onPage » s'exécute au chargement, puis à nouveau après un changement
// de page sans rechargement (voir la fin du fichier : la musique continue).
const pageSetups = [];
function onPage(setup) { pageSetups.push(setup); setup(); }

// Dates are supplied with a UTC offset; display uses the event's time zone.
let countdownTimer;
onPage(() => {
const eventDate = document.querySelector("#event-date");
const countdown = document.querySelector("#countdown");
clearInterval(countdownTimer);
if (eventDate && countdown) {
  const target = new Date(eventDate.dataset.date);
  const zone = eventDate.dataset.timezone || "Europe/Brussels";
  if (Number.isFinite(target.getTime())) {
    eventDate.textContent = new Intl.DateTimeFormat("fr-BE", {
      dateStyle: "full", timeStyle: "short", timeZone: zone
    }).format(target);
    const day = new Intl.DateTimeFormat("en-CA", {timeZone: zone, year: "numeric", month: "2-digit", day: "2-digit"});
    const tick = () => {
      const now = new Date();
      const diff = target - now;
      if (diff <= 0) {
        countdown.textContent = day.format(now) === day.format(target)
          ? "C'est le grand jour ! 🎉" : "Merci pour cette belle plongée ! 🫧";
        return;
      }
      const days = Math.floor(diff / 86400000);
      const hours = Math.floor(diff % 86400000 / 3600000);
      const minutes = Math.floor(diff % 3600000 / 60000);
      countdown.textContent = `${days} j · ${hours} h · ${minutes} min`;
    };
    tick();
    countdownTimer = setInterval(tick, 30000);
  } else {
    countdown.textContent = "Date à confirmer";
  }
}
});

// Musique de fond. Les navigateurs interdisent le son au chargement de la page :
// elle démarre au premier clic ou toucher de l'invité (hors champs de formulaire),
// sauf s'il l'a coupée avec le bouton. Elle reprend où elle en était d'une page à l'autre.
const MUSIC_VOLUME = 0.1;
// Pendant un effet sonore (Bob, Patrick, time cards…), la musique descend à 30 % de son niveau.
const MUSIC_DUCK = 0.3;
let duckMusic = () => {};
const music = document.querySelector("#bg-music");
const musicToggle = document.querySelector("#music-toggle");
const store = name => { try { return window[name] || null; } catch (_) { return null; } };
const readPref = (storage, key) => { try { return storage ? storage.getItem(key) : null; } catch (_) { return null; } };
const writePref = (storage, key, value) => { try { if (storage) storage.setItem(key, value); } catch (_) {} };
if (music && musicToggle) {
  // Le choix « couper la musique » est oublié à la fermeture du navigateur (sessionStorage).
  // Ancien choix permanent (localStorage, avant la v4.11) : effacé pour ne plus bloquer la musique.
  try { store("localStorage")?.removeItem("bikini-music"); } catch (_) {}
  const session = store("sessionStorage");
  const prefs = session;
  const resumeAt = Number(readPref(session, "bikini-music-time")) || 0;
  let gain = null;
  music.volume = MUSIC_VOLUME;
  // iPhone ignore audio.volume : on passe par Web Audio pour vraiment baisser le son.
  const setupVolume = () => {
    const Context = window.AudioContext || window.webkitAudioContext;
    if (gain || !Context) return;
    try {
      const context = new Context();
      gain = context.createGain();
      gain.gain.value = MUSIC_VOLUME;
      context.createMediaElementSource(music).connect(gain).connect(context.destination);
      music.volume = 1;
      gain.context.resume?.();
    } catch (_) { gain = null; music.volume = MUSIC_VOLUME; }
  };
  duckMusic = on => {
    const level = on ? MUSIC_VOLUME * MUSIC_DUCK : MUSIC_VOLUME;
    try {
      if (gain) gain.gain.setTargetAtTime(level, gain.context.currentTime, on ? 0.05 : 0.25);
      else music.volume = level;
    } catch (_) {}
  };
  const start = async () => {
    setupVolume();
    gain?.context.resume?.();
    if (resumeAt && !music.currentTime) {
      music.addEventListener("loadedmetadata", () => { music.currentTime = resumeAt; }, {once: true});
    }
    await music.play();
  };
  const update = () => {
    musicToggle.setAttribute("aria-pressed", String(!music.paused));
    musicToggle.classList.toggle("is-playing", !music.paused);
    musicToggle.textContent = music.paused ? "🎵 Activer la musique" : "🔊 Couper la musique";
  };
  musicToggle.addEventListener("click", async () => {
    try {
      if (music.paused) { await start(); writePref(prefs, "bikini-music", "on"); }
      else { music.pause(); writePref(prefs, "bikini-music", "off"); }
      update();
    } catch (_) { musicToggle.textContent = "Musique indisponible"; }
  });
  const autoStart = event => {
    const target = event.target;
    if (target && target.closest && target.closest("#music-toggle, input, textarea, select, label")) return;
    document.removeEventListener("click", autoStart, true);
    document.removeEventListener("keydown", autoStart, true);
    if (readPref(prefs, "bikini-music") === "off" || !music.paused) return;
    start().then(update).catch(() => {});
  };
  document.addEventListener("click", autoStart, true);
  document.addEventListener("keydown", autoStart, true);
  window.addEventListener("pagehide", () => {
    writePref(session, "bikini-music-time", String(music.currentTime || resumeAt));
  });
  music.addEventListener("pause", update);
  music.addEventListener("play", update);
}
// data-sfx : "fichier.mp3@version," — la version change quand le fichier est remplacé.
const availableSfx = new Map((document.body.dataset.sfx || "").split(",").filter(Boolean)
  .map(entry => { const [name, version = ""] = entry.split("@"); return [name, version]; }));

// Premier son présent parmi les noms donnés (ex. son « alt » absent → son principal).
function firstSfx(...names) { return names.find(name => availableSfx.has(name)) || null; }

// Son au hasard parmi les fichiers « prefix…mp3 » déposés, sans rejouer deux fois le même
// d'affilée. Sans fichier pour ce préfixe : n'importe quel autre effet sonore présent.
function randomSfx(prefix, last = null, random = Math.random) {
  const all = [...availableSfx.keys()];
  const own = all.filter(name => name.startsWith(prefix));
  let pool = own.length ? own : all;
  if (pool.length > 1) pool = pool.filter(name => name !== last);
  return pool.length ? pool[Math.floor(random() * pool.length)] : null;
}

// Mots d'un prénom sans accents ni majuscules (même règle que forms.name_words).
function nameWords(value) {
  return value.normalize("NFD").replace(/[\u0300-\u036f]/g, "").toLowerCase().match(/[a-z]+/g) || [];
}

// Intervention de la police : gyrophares plein écran (+ sirène en boucle si
// static/audio/sfx/police-sirene.mp3 est présent), pendant POLICE_DURATION millisecondes.
const POLICE_DURATION = 8000;

// Gyrophares rouge et bleu sur tout l'écran.
// Calque décoratif : ne bloque aucun clic, reste en place si la page change sans rechargement.
let policeLightsTimer;
function policeLights(duration = POLICE_DURATION) {
  let overlay = document.querySelector("#police-lights");
  if (!overlay) {
    overlay = document.createElement("div");
    overlay.id = "police-lights";
    overlay.className = "police-lights";
    overlay.setAttribute("aria-hidden", "true");
    overlay.innerHTML = '<span class="beacon beacon-red"></span><span class="beacon beacon-blue"></span>';
    document.body.append(overlay);
  }
  overlay.classList.remove("is-on");
  void overlay.offsetWidth;  // relance l'animation à chaque intervention
  overlay.classList.add("is-on");
  clearTimeout(policeLightsTimer);
  policeLightsTimer = setTimeout(() => {
    overlay.classList.remove("is-on");
    stopPoliceSiren();
  }, duration);
}

// Sirène : tourne en boucle pendant les gyrophares, puis s'éteint en fondu.
// La musique de fond reste baissée tant qu'elle joue (même règle que les effets sonores).
let policeSiren = null;
let sirenFade;
function startPoliceSiren() {
  const file = "police-sirene.mp3";
  if (!availableSfx.has(file)) return;
  try {
    if (!policeSiren) {
      policeSiren = new Audio(`/static/audio/sfx/${file}?v=${availableSfx.get(file)}`);
      policeSiren.loop = true;
      policeSiren.preload = "auto";
    }
    clearInterval(sirenFade);
    policeSiren.volume = SFX_VOLUME * 0.7;
    if (policeSiren.paused) policeSiren.currentTime = 0;
    playingSfx.add(policeSiren);
    duckMusic(true);
    const promise = policeSiren.play();
    if (promise && typeof promise.catch === "function") promise.catch(() => stopPoliceSiren(true));
  } catch (_) { /* sans son, l'intervention reste visible */ }
}
function stopPoliceSiren(immediately = false) {
  const siren = policeSiren;
  if (!siren) return;
  const finish = () => {
    clearInterval(sirenFade);
    siren.pause();
    playingSfx.delete(siren);
    if (!playingSfx.size) duckMusic(false);
  };
  if (immediately || siren.paused) return finish();
  // Fondu d'environ 0,8 s (ignoré sur iPhone, qui ne règle pas le volume : arrêt net).
  clearInterval(sirenFade);
  sirenFade = setInterval(() => {
    const next = siren.volume - 0.07;
    if (next <= 0.02) finish();
    else siren.volume = next;
  }, 80);
}

// Progressive enhancement: the server enforces the same RSVP rules without JS.
let resetRsvpForm = null;
window.addEventListener("pageshow", () => { if (resetRsvpForm) resetRsvpForm(); });
onPage(() => {
const rsvpForm = document.querySelector(".rsvp-form");
resetRsvpForm = null;
if (rsvpForm) {
  const details = document.querySelector("#attendance-details");
  const list = document.querySelector("#guest-list");
  const template = document.querySelector("#guest-template");
  const addButton = document.querySelector("#add-guest");
  const summary = document.querySelector("#guest-summary");
  const submit = rsvpForm.querySelector("button.cta[type=submit]");
  const max = Number(list?.dataset.max || 20);
  const cards = () => Array.from(list ? list.querySelectorAll("[data-guest]") : []);

  // Renumérote les champs guest-N-… après un ajout ou un retrait.
  const renumber = () => {
    cards().forEach((card, index) => {
      card.querySelectorAll("[name^='guest-']").forEach(input => {
        input.name = input.name.replace(/^guest-[^-]+-/, `guest-${index}-`);
      });
      const remove = card.querySelector("[data-guest-remove]");
      if (remove) { remove.value = `remove-${index}`; remove.hidden = cards().length === 1; }
      const number = card.querySelector("[data-guest-number]");
      if (number) number.textContent = String(index + 1);
      const label = card.querySelector("[data-guest-label]");
      if (label) label.textContent = `Prénom de la personne ${index + 1}`;
      const name = card.querySelector("input[name$='-name']");
      if (name) name.placeholder = index === 0 ? "Ton prénom" : "Prénom";
    });
    if (addButton) addButton.hidden = cards().length >= max;
  };

  const updatePresence = () => {
    const absent = rsvpForm.elements.attending.value === "no";
    details.hidden = absent;
    details.querySelectorAll("input, textarea").forEach(input => { input.disabled = absent; });
    document.querySelector("#absence-note").hidden = !absent;
    if (summary) {
      const all = cards();
      const kids = all.filter(card => card.querySelector("input[value=child]")?.checked).length;
      const adults = all.length - kids;
      const parts = [`${adults} adulte${adults > 1 ? "s" : ""}`];
      if (kids) parts.push(`${kids} enfant${kids > 1 ? "s" : ""}`);
      summary.textContent = `${all.length} personne${all.length > 1 ? "s" : ""} au total : ${parts.join(", ")}`;
    }
  };

  if (list && template) {
    addButton?.addEventListener("click", event => {
      event.preventDefault();
      if (cards().length >= max) return;
      list.insertAdjacentHTML("beforeend", template.innerHTML);
      renumber();
      updatePresence();
      cards().at(-1)?.querySelector("input[name$='-name']")?.focus();
    });
    list.addEventListener("click", event => {
      const remove = event.target.closest("[data-guest-remove]");
      if (!remove) return;
      event.preventDefault();
      if (cards().length > 1) remove.closest("[data-guest]").remove();
      renumber();
      updatePresence();
      cards()[0]?.querySelector("input[name$='-name']")?.focus();
    });
    renumber();
  }

  // Police de Bikini Bottom : certains prénoms sont refoulés (liste dans app/forms.py).
  // Vérifié au clic, pour que le son police.mp3 puisse jouer (le serveur refuse aussi).
  const policeAlert = document.querySelector("#police-alert");
  const banned = new Set((rsvpForm.dataset?.banned || "").split(" ").filter(Boolean));
  let bannedLabels = {};
  try { bannedLabels = JSON.parse(rsvpForm.dataset?.bannedLabels || "{}"); } catch (_) { /* libellés par défaut */ }
  // Prénom refoulé (tel qu'affiché, ex. « Océane »), ou null.
  const policeStop = () => {
    for (const input of rsvpForm.querySelectorAll("#first_name, input[name$='-name']")) {
      if (input.disabled) continue;
      const word = nameWords(input.value).find(w => banned.has(w));
      if (word) return bannedLabels[word] || word;
    }
    return null;
  };
  const policeText = document.querySelector("#police-text");
  const showPolice = name => {
    if (name && policeText?.dataset.template) policeText.textContent = policeText.dataset.template.replace("{name}", name);
    policeAlert.hidden = false;
    policeAlert.classList.remove("is-flashing");
    void policeAlert.offsetWidth;
    policeAlert.classList.add("is-flashing");
    policeAlert.focus({preventScroll: true});
    policeAlert.scrollIntoView({behavior: "smooth", block: "center"});
    policeLights();
    startPoliceSiren();
    playSfx("police.mp3");
  };
  if (policeAlert && !policeAlert.hidden) setTimeout(showPolice, 0);  // refus renvoyé par le serveur

  // Champs obligatoires : une pop-up liste ce qui manque (au lieu des bulles du navigateur).
  const missingDialog = document.querySelector("#missing-dialog");
  const attendingField = document.querySelector("#attending-field");
  const missingFields = () => {
    const missing = [];
    rsvpForm.querySelectorAll("[data-missing]").forEach(input => {
      if (!input.value.trim()) missing.push({label: input.dataset.missing, focus: input, mark: input});
    });
    if (!rsvpForm.elements.attending?.value) {
      missing.push({label: "Ta présence (oui ou non)", focus: rsvpForm.querySelector("input[name=attending]"), mark: attendingField});
    }
    return missing;
  };
  let focusAfterDialog = null;
  const showMissing = missing => {
    missing.forEach(({mark}) => mark?.setAttribute("aria-invalid", "true"));
    focusAfterDialog = missing[0].focus;
    const listEl = missingDialog.querySelector("#missing-list");
    listEl.replaceChildren(...missing.map(({label}) => {
      const item = document.createElement("li");
      item.textContent = label;
      return item;
    }));
    if (typeof missingDialog.showModal === "function") missingDialog.showModal();
    else missingDialog.setAttribute("open", "");
  };
  if (missingDialog) {
    rsvpForm.noValidate = true;  // la pop-up remplace la validation native (le serveur vérifie aussi)
    missingDialog.addEventListener("close", () => {
      focusAfterDialog?.focus();
      focusAfterDialog?.scrollIntoView({behavior: "smooth", block: "center"});
    });
    missingDialog.addEventListener("click", event => {
      if (event.target === missingDialog) missingDialog.close();  // clic sur le fond
    });
  }
  const clearMissing = event => {
    const field = event?.target;
    if (!field) return;
    if (field.matches?.("[data-missing]") && field.value.trim()) field.removeAttribute("aria-invalid");
    if (field.name === "attending") attendingField?.removeAttribute("aria-invalid");
  };

  const onFieldChange = event => { updatePresence(); clearMissing(event); };
  rsvpForm.addEventListener("input", onFieldChange);
  rsvpForm.addEventListener("change", onFieldChange);
  rsvpForm.addEventListener("submit", event => {
    if (event.submitter && event.submitter.name === "action") return;
    const bannedName = policeAlert && banned.size ? policeStop() : null;
    if (bannedName) {
      event.preventDefault();
      showPolice(bannedName);
      return;
    }
    const missing = missingDialog ? missingFields() : [];
    if (missing.length) {
      event.preventDefault();
      showMissing(missing);
      return;
    }
    submit.disabled = true;
    submit.textContent = "Enregistrement en cours…";
    rsvpForm.setAttribute("aria-busy", "true");
  });
  resetRsvpForm = () => {
    submit.disabled = false;
    submit.textContent = submit.dataset.label || "Envoyer ma réponse 🍍";
    rsvpForm.removeAttribute("aria-busy");
    updatePresence();
  };
  updatePresence();
  document.querySelector("#form-errors")?.focus();
}
});

// Boutons « Copier » (lien de modification) et confirmations de l'administration.
onPage(() => {
document.querySelectorAll("[data-copy]").forEach(button => {
  button.addEventListener("click", async () => {
    const input = document.querySelector(button.dataset.copy);
    if (!input) return;
    try {
      await navigator.clipboard.writeText(input.value);
    } catch (_) {
      input.select();
      document.execCommand?.("copy");
    }
    const label = button.textContent;
    button.textContent = "✓ Copié !";
    setTimeout(() => { button.textContent = label; }, 1800);
  });
});
document.querySelectorAll("[data-confirm]").forEach(button => {
  button.addEventListener("click", event => {
    if (!window.confirm(button.dataset.confirm)) event.preventDefault();
  });
});
});

// ===== Sound effects engine V2.6 =====
const SFX_VOLUME = 1;
const sfxCache = new Map();
const playingSfx = new Set();

function playSfx(filename) {
  if (!filename || !availableSfx.has(filename)) return;

  try {
    let audio = sfxCache.get(filename);

    if (!audio) {
      audio = new Audio(`/static/audio/sfx/${filename}?v=${availableSfx.get(filename)}`);
      audio.preload = "auto";
      audio.volume = SFX_VOLUME;
      // La musique remonte quand plus aucun effet ne joue.
      const release = () => {
        if (!audio.paused && !audio.ended) return;  // « pause » de la remise à zéro : le son rejoue déjà
        playingSfx.delete(audio);
        if (!playingSfx.size) duckMusic(false);
      };
      audio.addEventListener("ended", release);
      audio.addEventListener("pause", release);
      audio.addEventListener("error", release);
      sfxCache.set(filename, audio);
    }

    audio.pause();
    audio.currentTime = 0;

    playingSfx.add(audio);
    duckMusic(true);
    const promise = audio.play();
    if (promise && typeof promise.catch === "function") {
      promise.catch(() => {
        playingSfx.delete(audio);
        if (!playingSfx.size) duckMusic(false);
        // Fichier absent ou lecture refusée : on garde l'easter egg silencieux.
      });
    }
  } catch (_) {
    // Les easter eggs restent fonctionnels même sans audio.
  }
}

// Préchargement discret : sans lui, chaque son n'est téléchargé qu'au premier clic
// (petit blanc avant le « MA JAMBE »). Une fois la page affichée et au calme, on met
// les effets en cache HTTP un par un. Pas sur connexion « économie de données ».
function prefetchSfx() {
  if (prefetchSfx.done || typeof fetch !== "function") return;
  prefetchSfx.done = true;
  if (navigator.connection?.saveData) return;
  const queue = [...availableSfx.entries()];
  const next = () => {
    const entry = queue.shift();
    if (!entry) return;
    const [name, version] = entry;
    fetch(`/static/audio/sfx/${name}?v=${version}`, {priority: "low"}).then(r => r.blob()).catch(() => {}).finally(next);
  };
  next();
}
if (availableSfx.size) {
  const startPrefetch = () => (window.requestIdleCallback || setTimeout)(prefetchSfx, {timeout: 3000});
  if (document.readyState === "complete") startPrefetch();
  else window.addEventListener("load", startPrefetch, {once: true});
}

// ===== Easter eggs Bikini Bottom =====
let toastTimer;

// Avatars dessinés : un nom de mascotte affiche son image, sinon l'emoji tel quel.
const MASCOTS = new Set(["eponge", "etoile", "escargot", "plancton", "calamar"]);
const assetVersion = document.body.dataset.version || "";
function mascotImage(name, className = "") {
  const image = document.createElement("img");
  image.src = `/static/mascots/${name}.svg?v=${assetVersion}`;
  image.alt = "";
  if (className) image.className = className;
  return image;
}
function setAvatar(target, avatar) {
  if (MASCOTS.has(avatar)) target.replaceChildren(mascotImage(avatar));
  else target.textContent = avatar;
}

function showEasterEgg(name, avatar, text, element, soundFile = null) {
  const easterToast = document.querySelector("#easter-toast");
  if (!easterToast) return;
  const toastAvatar = document.querySelector("#toast-avatar");
  const toastName = document.querySelector("#toast-name");
  const toastText = document.querySelector("#toast-text");

  toastName.textContent = name;
  setAvatar(toastAvatar, avatar);
  toastText.textContent = text;

  easterToast.classList.add("show");

  if (element) {
    element.classList.remove("easter-bounce");
    void element.offsetWidth;
    element.classList.add("easter-bounce");
  }

  playSfx(soundFile);

  clearTimeout(toastTimer);
  toastTimer = setTimeout(() => {
    easterToast.classList.remove("show");
  }, 4200);
}

onPage(() => {
const patrick = document.querySelector("#patrick-easteregg");
const bob = document.querySelector("#bob-easteregg");

let patrickClicks = 0;
if (patrick) {
  patrick.addEventListener("click", () => {
    patrickClicks++;

    const messages = [
      "La mayonnaise est-elle un instrument ?",
      "Le raifort n'est pas un instrument non plus.",
      "Je pensais que c'était les toilettes.",
      "On peut manger maintenant ?"
    ];

    const text = messages[(patrickClicks - 1) % messages.length];
    showEasterEgg("Patrick", "etoile", text, patrick, patrickClicks === 1 ? "patrick-mayo.mp3" : "patrick-alt.mp3");
  });
}

let bobClicks = 0;
if (bob) {
  bob.addEventListener("click", () => {
    bobClicks++;

    const messages = [
      "Je suis prêt !",
      "Bienvenue à Bikini Bottom !",
      "Le registre des invités est prêt, capitaine !",
      "Un pâté de crabe pour la table 30 !"
    ];

    const text = messages[(bobClicks - 1) % messages.length];
    showEasterEgg("Bob", "eponge", text, bob, bobClicks === 1 ? "bob-ready.mp3" : firstSfx("bob-alt.mp3", "bob-ready.mp3"));
  });
}

// Date de la fête : un son au hasard à chaque clic (fichiers date-….mp3).
const dateSecret = document.querySelector("#event-date");
if (dateSecret) {
  let lastDateSound = null;
  const messages = [
    "Note-le dans ton agenda, moussaillon !",
    "Pas de retard : les platines n'attendent pas !",
    "Ce jour-là, tout Bikini Bottom sera au rendez-vous.",
    "Même Gary a bloqué la date.",
    "Compte à rebours lancé… glou glou !",
    "Prépare ta plus belle chemise hawaïenne 🌺",
  ];
  const surprise = () => {
    lastDateSound = randomSfx("date-", lastDateSound);
    showEasterEgg("Bikini Bottom", "🗓️", messages[Math.floor(Math.random() * messages.length)], dateSecret, lastDateSound);
  };
  dateSecret.addEventListener("click", surprise);
  dateSecret.addEventListener("keydown", event => {
    if (event.key === "Enter" || event.key === " ") { event.preventDefault(); surprise(); }
  });
}
});

// Petit Konami code : ↑ ↑ ↓ ↓ ← → ← → B A
const konami = [
  "ArrowUp", "ArrowUp", "ArrowDown", "ArrowDown",
  "ArrowLeft", "ArrowRight", "ArrowLeft", "ArrowRight",
  "b", "a"
];
let konamiIndex = 0;

document.addEventListener("keydown", (event) => {
  if (event.target.closest("input, textarea, select, [contenteditable]")) return;
  const key = event.key.length === 1 ? event.key.toLowerCase() : event.key;

  if (key === konami[konamiIndex]) {
    konamiIndex++;

    if (konamiIndex === konami.length) {
      showEasterEgg(
        "Bikini Bottom",
        "🪼",
        "Mode méduses activé ! Tu as trouvé le code secret.",
        null,
        "konami.mp3"
      );

      document.body.classList.add("jellyfish-party");
      setTimeout(() => document.body.classList.remove("jellyfish-party"), 7000);
      konamiIndex = 0;
    }
  } else {
    konamiIndex = 0;
  }
});


// ===== Easter eggs V2.5 =====
let chumMode = false;
onPage(() => {
const countdownSecret = document.querySelector("#countdown");
if (countdownSecret) {
  let timeClicks = 0;
  let lastTimeCard = null;

  countdownSecret.addEventListener("click", () => {
    timeClicks++;
    // Avec des time cards « date-….mp3 » : une au hasard ; sinon time-card.mp3.
    const hasCards = [...availableSfx.keys()].some(name => name.startsWith("date-"));
    lastTimeCard = hasCards ? randomSfx("date-", lastTimeCard) : "time-card.mp3";

    const texts = [
      "3 heures plus tard…",
      "Encore plus tard…",
      "Beaucoup, beaucoup, beaucoup plus tard…",
      "Un moment ridiculement long plus tard…"
    ];

    showEasterEgg(
      "Narrateur",
      "⏳",
      texts[(timeClicks - 1) % texts.length],
      countdownSecret,
      lastTimeCard
    );
  });
}

const gary = document.querySelector("#gary-easteregg");
if (gary) {
  let garyClicks = 0;

  gary.addEventListener("click", () => {
    garyClicks++;

    const messages = [
      "Miaou.",
      "Miaaou.",
      "MIAOU.",
      "Gary semble juger tes choix.",
      "Miaou. (Traduction : donne-moi à manger.)"
    ];

    showEasterEgg(
      "Gary",
      "escargot",
      messages[(garyClicks - 1) % messages.length],
      gary,
      "gary-meow.mp3"
    );
  });
}

const chumToggle = document.querySelector("#chum-toggle");

if (chumToggle) {
  chumToggle.addEventListener("click", () => {
    chumMode = !chumMode;
    document.body.classList.toggle("chum-mode", chumMode);

    showEasterEgg(
      chumMode ? "Plankton" : "Bikini Bottom",
      chumMode ? "plancton" : "🍍",
      chumMode
        ? "HAHA ! Le site est maintenant sous le contrôle du Chum Bucket !"
        : "Le Crabe Croustillant reprend le contrôle.",
      chumToggle,
      chumMode ? "plankton.mp3" : "krusty-return.mp3"
    );

    if (chumMode) chumToggle.textContent = "🍔 Revenir au Crabe Croustillant";
    else chumToggle.replaceChildren(mascotImage("plancton", "chum-icon"), " Ne surtout pas cliquer ici");
  });
  if (chumMode) chumToggle.textContent = "🍔 Revenir au Crabe Croustillant";
}

// Secret : Fred, le poisson à la jambe douloureuse. Un « E » de plus à chaque clic.
const fred = document.querySelector("#fred-easteregg");
if (fred) {
  let fredClicks = 0;
  let lastFredCry = null;
  fred.addEventListener("click", () => {
    fredClicks++;
    const cry = `MA JAMBE${"E".repeat(Math.min(4 + fredClicks, 24))} !${fredClicks > 3 ? "!!" : ""}`;
    // Cris séparés « fred-jambe-*.mp3 » joués au hasard ; sinon le fichier unique.
    const hasCries = [...availableSfx.keys()].some(name => name.startsWith("fred-jambe-"));
    const sound = hasCries ? randomSfx("fred-jambe-", lastFredCry) : firstSfx("fred-jambe.mp3");
    // Un cri à la fois : le nouveau coupe le précédent.
    if (lastFredCry && lastFredCry !== sound) sfxCache.get(lastFredCry)?.pause();
    lastFredCry = sound;
    showEasterEgg("Fred", "🐟", cry, fred, sound);
    const page = document.querySelector("#main-content");
    if (page) {
      page.classList.remove("fred-ouch");
      void page.offsetWidth;
      page.classList.add("fred-ouch");
    }
  });
}

// Secret : clic sur le panneau Bikini Bottom
const stageSign = document.querySelector(".stage-sign");
if (stageSign) {
  stageSign.addEventListener("click", () => {
    showEasterEgg(
      "Annonce publique",
      "📢",
      "Attention citoyens de Bikini Bottom : la fête approche !",
      stageSign,
      "announcement.mp3"
    );
  });
}
});

// Secret : 5 clics sur le logo
const brandSecret = document.querySelector(".brand");
if (brandSecret) {
  let brandClicks = 0;
  let brandReset;

  brandSecret.addEventListener("click", (event) => {
    if (location.pathname !== "/" || event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;
    event.preventDefault();
    brandClicks++;

    clearTimeout(brandReset);
    brandReset = setTimeout(() => brandClicks = 0, 1800);

    if (brandClicks >= 5) {
      event.preventDefault();
      brandClicks = 0;

      showEasterEgg(
        "Carlo",
        "calamar",
        "Vous êtes tous des sauvages.",
        brandSecret,
        "squidward.mp3"
      );
    }
  });
}

// ===== Changement de page sans rechargement, pour que la musique continue =====
// Actif uniquement quand la musique joue : on remplace le contenu de la page au lieu
// de la recharger. En cas de problème, retour à la navigation classique.
const musicPlaying = () => Boolean(music && !music.paused);
// Page affichée (sans l'ancre) : un lien « #… » sur la même page déclenche aussi
// popstate, il ne faut alors ni recharger ni remonter en haut.
const pageKey = () => location.pathname + location.search;
let shownPage = pageKey();
const bypassForms = new WeakSet();
function swappable(url) {
  return url.origin === location.origin && !url.pathname.startsWith("/admin")
    && !url.pathname.startsWith("/static/") && !/\.(ics|csv|txt)$/.test(url.pathname);
}
async function visit(url, options = {}, push = true) {
  const response = await fetch(url, {credentials: "same-origin", ...options});
  if (!(response.headers.get("content-type") || "").includes("text/html")) throw new Error("not html");
  const page = new DOMParser().parseFromString(await response.text(), "text/html");
  const main = page.querySelector("#main-content");
  if (!main) throw new Error("no main");
  document.querySelector("#main-content").replaceWith(document.adoptNode(main));
  document.title = page.title;
  const finalUrl = response.url || String(url);
  if (push && finalUrl !== location.href) history.pushState({bikini: true}, "", finalUrl);
  shownPage = pageKey();
  window.scrollTo(0, 0);
  pageSetups.forEach(setup => setup());
  if (window.bikiniAssetDisplay) window.bikiniAssetDisplay();
  main.setAttribute("tabindex", "-1");
  if (!document.querySelector("#form-errors")) main.focus({preventScroll: true});
}
document.addEventListener("click", event => {
  if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) return;
  const link = event.target.closest && event.target.closest("a[href]");
  if (!link || link.target || link.hasAttribute("download") || !musicPlaying()) return;
  const url = new URL(link.href, location.href);
  if (!swappable(url) || (url.pathname === location.pathname && url.hash)) return;
  event.preventDefault();
  visit(url.href).catch(() => { location.href = url.href; });
});
document.addEventListener("submit", event => {
  const form = event.target;
  if (event.defaultPrevented || !musicPlaying() || bypassForms.has(form)) return;
  const action = new URL(form.getAttribute("action") || location.href, location.href);
  if (!swappable(action)) return;
  event.preventDefault();
  const submitter = event.submitter || null;
  let data;
  try { data = new FormData(form, submitter); } catch (_) {
    data = new FormData(form);
    if (submitter && submitter.name) data.append(submitter.name, submitter.value);
  }
  const body = new URLSearchParams(data);
  const request = (form.method || "get").toLowerCase() === "post"
    ? visit(action.href, {method: "POST", body})
    : visit(`${action.origin}${action.pathname}?${body}`);
  request.catch(() => {
    bypassForms.add(form);
    if (submitter) submitter.disabled = false;
    form.requestSubmit(submitter && submitter.form === form ? submitter : undefined);
  });
});
window.addEventListener("popstate", () => {
  if (pageKey() === shownPage) return;
  if (musicPlaying()) visit(location.href, {}, false).catch(() => location.reload());
  else location.reload();
});

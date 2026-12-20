const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../public/static/js/app.js'), 'utf8')
  .split('// ===== Sound effects engine')[0];

function run(elements = {}, now = '2027-07-02T10:00:00Z') {
  class Clock extends Date { constructor(value) { super(value === undefined ? now : value); } }
  const window = { events: {}, addEventListener(name, fn) { this.events[name] = fn; } };
  const document = { events: {}, querySelector: selector => elements[selector] || null,
    querySelectorAll: () => [], body: {dataset: {}},
    addEventListener(name, fn) { this.events[name] = fn; }, removeEventListener(name) { delete this.events[name]; } };
  window.document = document;
  if (elements.localStorage) window.localStorage = elements.localStorage;
  if (elements.sessionStorage) window.sessionStorage = elements.sessionStorage;
  vm.runInNewContext(script, { Date: Clock, Intl, Number, Math, Set, Map, Array, String, document, window, setInterval() {}, clearInterval() {} });
  return window;
}


test('countdown covers future, event day, past and invalid date', () => {
  const date = {dataset: {date: '2027-07-03T18:00:00+02:00', timezone: 'Europe/Brussels'}};
  const countdown = {};
  const elements = {'#event-date': date, '#countdown': countdown};
  run(elements);
  assert.match(countdown.textContent, /1 j/);
  run(elements, '2027-07-03T19:00:00Z');
  assert.match(countdown.textContent, /grand jour/);
  run(elements, '2027-07-04T19:00:00Z');
  assert.match(countdown.textContent, /Merci/);
  date.dataset.date = 'invalid';
  run(elements);
  assert.equal(countdown.textContent, 'Date à confirmer');
});

// Fiche personne simulée : champs nommés guest-N-…, choix adulte/enfant.
function card(name, child = false) {
  const inputs = [{name: `guest-9-name`, value: name}, {name: 'guest-9-kind', value: 'child', checked: child}];
  return {
    removed: false, inputs,
    querySelectorAll: () => inputs,
    querySelector(selector) {
      if (selector === 'input[value=child]') return inputs[1];
      if (selector === "input[name$='-name']") return inputs[0];
      return null;
    },
  };
}

test('absence disables guest fields; summary counts adults and children; fields are renumbered', () => {
  const cards = [card('Élodie'), card('Lou', true)];
  const list = {dataset: {max: '20'}, querySelectorAll: () => cards, addEventListener() {}};
  const field = {disabled: false};
  const button = {dataset: {label: 'Envoyer ma réponse 🍍'}};
  const form = {elements: {attending: {value: 'no'}}, events: {},
    querySelector() { return button; }, addEventListener(name, fn) {this.events[name] = fn;},
    setAttribute() {}, removeAttribute() {}};
  const details = {querySelectorAll: () => [field]};
  const summary = {};
  const note = {};
  const add = {addEventListener() {}};
  const window = run({'.rsvp-form': form, '#attendance-details': details, '#guest-list': list,
    '#guest-template': {innerHTML: ''}, '#add-guest': add, '#guest-summary': summary, '#absence-note': note});
  assert.deepEqual(cards.map(c => c.inputs[0].name), ['guest-0-name', 'guest-1-name']);
  assert.equal(details.hidden, true);
  assert.equal(field.disabled, true);
  assert.equal(note.hidden, false);
  form.elements.attending.value = 'yes';
  form.events.change();
  assert.equal(details.hidden, false);
  assert.equal(field.disabled, false);
  assert.equal(summary.textContent, '2 personnes au total : 1 adulte, 1 enfant');
  form.events.submit({submitter: {name: 'action'}});
  assert.notEqual(button.disabled, true);
  form.events.submit({submitter: button});
  assert.equal(button.disabled, true);
  window.events.pageshow();
  assert.equal(button.disabled, false);
  assert.equal(button.textContent, 'Envoyer ma réponse 🍍');
});

function storage(values = {}) {
  return { getItem: key => values[key] ?? null, setItem(key, value) { values[key] = value; },
    removeItem(key) { delete values[key]; }, values };
}
function player() {
  return {paused: true, playCalls: 0, currentTime: 0, async play() {this.playCalls++; this.paused = false;},
    pause() {this.paused = true;}, addEventListener() {}};
}
function toggleButton() {
  return {events: {}, setAttribute() {}, classList: {toggle() {}},
    addEventListener(name, fn) {this.events[name] = fn;}};
}
const page = {closest: () => null};

test('music starts on the first click on the page, quietly, but not from form fields', async () => {
  const music = player();
  const window = run({'#bg-music': music, '#music-toggle': toggleButton(), sessionStorage: storage()});
  const document = window.document;
  assert.equal(music.playCalls, 0);
  assert.equal(music.volume, 0.1);
  document.events.click({target: {closest: () => ({})}});  // clic dans un champ : pas de musique
  assert.equal(music.playCalls, 0);
  await document.events.click({target: page});
  assert.equal(music.playCalls, 1);
  assert.equal(document.events.click, undefined);  // une seule tentative
});

test('music stays off for the browser session once the guest turned it off', async () => {
  const music = player();
  const session = storage();
  const toggle = toggleButton();
  let window = run({'#bg-music': music, '#music-toggle': toggle, sessionStorage: session});
  await toggle.events.click();
  assert.equal(music.playCalls, 1);
  assert.match(toggle.textContent, /Couper/);
  await toggle.events.click();
  assert.equal(music.paused, true);
  assert.equal(session.values['bikini-music'], 'off');
  // Même session (autre page) : la musique reste coupée.
  const next = player();
  window = run({'#bg-music': next, '#music-toggle': toggleButton(), sessionStorage: session});
  await window.document.events.click({target: page});
  assert.equal(next.playCalls, 0);
  // Navigateur rouvert (nouvelle session) : la musique repart au premier clic.
  const reopened = player();
  window = run({'#bg-music': reopened, '#music-toggle': toggleButton(), sessionStorage: storage()});
  await window.document.events.click({target: page});
  assert.equal(reopened.playCalls, 1);
});

test('an old permanent "off" choice no longer blocks the music and is erased', async () => {
  const music = player();
  const old = storage({'bikini-music': 'off'});
  const window = run({'#bg-music': music, '#music-toggle': toggleButton(), localStorage: old, sessionStorage: storage()});
  assert.equal(old.values['bikini-music'], undefined);
  await window.document.events.click({target: page});
  assert.equal(music.playCalls, 1);
});

// Navigation sans rechargement (musique) : un lien « #ancre » déclenche popstate,
// qui ne doit ni recharger la page ni remonter en haut.
test('popstate on a same-page anchor neither reloads nor scrolls to top', () => {
  const nav = fs.readFileSync(path.join(__dirname, '../public/static/js/app.js'), 'utf8')
    .split('// ===== Changement de page sans rechargement')[1].split('\n').slice(1).join('\n');
  const calls = {fetch: 0, reload: 0, scroll: 0};
  const location = {pathname: '/', search: '', href: 'http://x/', origin: 'http://x', reload() { calls.reload++; }};
  const window = {events: {}, addEventListener(name, fn) { this.events[name] = fn; }, scrollTo() { calls.scroll++; }};
  const document = {addEventListener() {}};
  const fetch = () => { calls.fetch++; return new Promise(() => {}); };
  for (const paused of [false, true]) {
    vm.runInNewContext(nav, {music: {paused}, pageSetups: [], document, window, location, history: {}, fetch, URL, WeakSet});
    location.href = 'http://x/#guide-title';
    window.events.popstate();
    assert.deepEqual(calls, {fetch: 0, reload: 0, scroll: 0});
  }
  location.pathname = '/rsvp';
  window.events.popstate();
  assert.equal(calls.reload, 1);
});

// Sons : helpers définis avant le moteur audio, testés sans navigateur.
function soundHelpers(files) {
  const context = { document: { querySelector: () => null, querySelectorAll: () => [], body: { dataset: { sfx: files.map(f => `${f}@1`).join(',') } },
    addEventListener() {}, removeEventListener() {} }, Date, Intl, Number, Math, Set, Map, Array, String,
    setInterval() {}, clearInterval() {} };
  context.window = { addEventListener() {}, document: context.document };
  vm.runInNewContext(script, context);
  return context;
}

test('Bob alt sound falls back to the main sound when absent', () => {
  assert.equal(soundHelpers(['bob-ready.mp3']).firstSfx('bob-alt.mp3', 'bob-ready.mp3'), 'bob-ready.mp3');
  assert.equal(soundHelpers(['bob-ready.mp3', 'bob-alt.mp3']).firstSfx('bob-alt.mp3', 'bob-ready.mp3'), 'bob-alt.mp3');
  assert.equal(soundHelpers([]).firstSfx('bob-alt.mp3', 'bob-ready.mp3'), null);
});

test('date sounds are random among date-*.mp3, never twice in a row, with a fallback', () => {
  const { randomSfx } = soundHelpers(['bob-ready.mp3', 'date-1.mp3', 'date-krabs.mp3', 'date-yeah.mp3']);
  const seen = new Set();
  let last = null;
  for (const r of [0, .2, .4, .6, .8, .99, 0, .5]) {
    const pick = randomSfx('date-', last, () => r);
    assert.match(pick, /^date-/);
    assert.notEqual(pick, last);
    seen.add(pick); last = pick;
  }
  assert.equal(seen.size, 3);
  assert.equal(randomSfx('date-', 'date-1.mp3', () => 0), 'date-krabs.mp3');
  const fallback = soundHelpers(['gary-meow.mp3']).randomSfx('date-', null, () => 0);
  assert.equal(fallback, 'gary-meow.mp3');
  assert.equal(soundHelpers(['date-solo.mp3']).randomSfx('date-', 'date-solo.mp3', () => 0), 'date-solo.mp3');
  assert.equal(soundHelpers([]).randomSfx('date-'), null);
});

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const script = fs.readFileSync(path.join(__dirname, '../public/static/js/asset-display.js'), 'utf8');

function asset(name, complete, width) {
  const fallback = {hidden: true};
  const classes = new Set(['has-character-image']);
  const container = {classList: {toggle(name, active) {if (active) classes.add(name); else classes.delete(name);}}};
  const image = {hidden: false, complete, naturalWidth: width,
    dataset: {fallback: name + '-placeholder', container: name + '-easteregg'},
    events: {}, addEventListener(name, fn) {this.events[name] = fn;}};
  return {image, fallback, container, classes};
}
function run(...assets) {
  const elements = new Map();
  assets.forEach(({image, fallback, container}) => {
    elements.set(image.dataset.fallback, fallback);
    elements.set(image.dataset.container, container);
  });
  vm.runInNewContext(script, {document: {
    querySelectorAll: () => assets.map(a => a.image),
    getElementById: id => elements.get(id) || null,
  }});
}

test('cached valid Patrick stays visible without the main application script', () => {
  const patrick = asset('patrick', true, 640);
  run(patrick);
  assert.equal(patrick.image.hidden, false);
  assert.equal(patrick.fallback.hidden, true);
});
test('loading image remains visible until its load event', () => {
  const patrick = asset('patrick', false, 0);
  run(patrick);
  assert.equal(patrick.image.hidden, false);
  patrick.image.naturalWidth = 640;
  patrick.image.events.load();
  assert.equal(patrick.fallback.hidden, true);
});
test('cached broken image restores the fallback', () => {
  const patrick = asset('patrick', true, 0);
  run(patrick);
  assert.equal(patrick.image.hidden, true);
  assert.equal(patrick.fallback.hidden, false);
  assert.equal(patrick.classes.has('has-character-image'), false);
});
test('image failure and later recovery update both surfaces', () => {
  const patrick = asset('patrick', false, 0);
  run(patrick);
  patrick.image.events.error();
  assert.equal(patrick.fallback.hidden, false);
  patrick.image.naturalWidth = 640;
  patrick.image.events.load();
  assert.equal(patrick.image.hidden, false);
  assert.equal(patrick.fallback.hidden, true);
});
test('broken Bob does not prevent Patrick from displaying', () => {
  const bob = asset('bob', true, 0);
  const patrick = asset('patrick', true, 640);
  run(bob, patrick);
  assert.equal(bob.fallback.hidden, false);
  assert.equal(patrick.image.hidden, false);
});

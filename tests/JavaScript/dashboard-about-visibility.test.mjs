import fs from 'node:fs';
import vm from 'node:vm';
import assert from 'node:assert/strict';

const source = fs.readFileSync(new URL('../../media/com_breezingformsng/js/admin/dashboard.js', import.meta.url), 'utf8');
const start = source.indexOf('function initialiseAboutVisibility()');
assert.ok(start >= 0, 'initialiseAboutVisibility exists');
const next = source.indexOf('\n    function ', start + 1);
const fn = source.slice(start, next);

function run(initial, storageBlocked = false) {
  const handlers = new Map();
  const store = new Map(initial ? [['bfng.dashboard.aboutHidden', '1']] : []);
  const element = (name) => ({
    hidden: false, focused: false,
    addEventListener(type, handler) { handlers.set(name + ':' + type, handler); },
    focus() { this.focused = true; }
  });
  const els = { top: element('top'), restore: element('restore'), hide: element('hide'), show: element('show') };
  const selectors = {
    '[data-bf-about-top]': els.top, '[data-bf-about-restore]': els.restore,
    '[data-bf-about-hide]': els.hide, '[data-bf-about-show]': els.show
  };
  const localStorage = storageBlocked
    ? { getItem() { throw new Error('blocked'); }, setItem() { throw new Error('blocked'); }, removeItem() { throw new Error('blocked'); } }
    : { getItem: (k) => (store.has(k) ? store.get(k) : null), setItem: (k, v) => store.set(k, v), removeItem: (k) => store.delete(k) };
  vm.runInNewContext(fn + '\ninitialiseAboutVisibility();', {
    document: { querySelector: (selector) => selectors[selector] || null },
    window: { localStorage }
  });

  return { els, handlers, store };
}

// Shown by default, with no way back button.
let t = run(false);
assert.equal(t.els.top.hidden, false, 'block shown by default');
assert.equal(t.els.restore.hidden, true, 'show button hidden while the block is shown');

// The cross hides the block, keeps the choice and moves the focus to the show button.
t.handlers.get('hide:click')();
assert.equal(t.els.top.hidden, true, 'cross hides the block');
assert.equal(t.els.restore.hidden, false, 'show button appears');
assert.equal(t.store.get('bfng.dashboard.aboutHidden'), '1', 'choice kept');
assert.equal(t.els.show.focused, true, 'focus moves to the show button');

// Show brings it back and forgets the choice.
t.handlers.get('show:click')();
assert.equal(t.els.top.hidden, false, 'show button restores the block');
assert.equal(t.els.restore.hidden, true, 'show button hidden again');
assert.equal(t.store.has('bfng.dashboard.aboutHidden'), false, 'choice forgotten');
assert.equal(t.els.hide.focused, true, 'focus returns to the cross');

// A remembered choice hides the block at load.
t = run(true);
assert.equal(t.els.top.hidden, true, 'remembered choice hides the block');
assert.equal(t.els.restore.hidden, false, 'show button available');

// Blocked storage never breaks the page: the block still hides for this visit.
t = run(false, true);
t.handlers.get('hide:click')();
assert.equal(t.els.top.hidden, true, 'hides without storage');
console.log('dashboard about visibility: ok');

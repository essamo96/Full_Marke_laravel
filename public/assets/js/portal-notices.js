/**
 * Portal circulars: counts what this browser has not seen yet, flags those
 * cards as "new", and marks everything seen once the modal has been opened.
 * Pinned circulars the user has not seen open the modal once, automatically.
 */
(function () {
  'use strict';

  var STORE = 'fma-notices-seen';
  var modalEl = document.getElementById('portalNoticesModal');
  if (!modalEl) return;

  var trigger = document.getElementById('portalNoticesTrigger');
  var cards = Array.prototype.slice.call(modalEl.querySelectorAll('[data-seen-key]'));

  function readSeen() {
    try { return JSON.parse(localStorage.getItem(STORE) || '[]'); } catch (e) { return []; }
  }

  function writeSeen(keys) {
    try { localStorage.setItem(STORE, JSON.stringify(keys.slice(-200))); } catch (e) { /* private mode */ }
  }

  function unseenCards() {
    var seen = readSeen();
    return cards.filter(function (c) { return seen.indexOf(c.getAttribute('data-seen-key')) === -1; });
  }

  function paintTrigger() {
    if (!trigger) return;
    var count = unseenCards().length;
    trigger.classList.toggle('has-unseen', count > 0);
    var badge = trigger.querySelector('[data-notices-count]');
    if (badge) badge.textContent = count > 9 ? '9+' : String(count);
  }

  // Flag "new" cards when the modal opens, then remember them as seen.
  modalEl.addEventListener('show.bs.modal', function () {
    var fresh = unseenCards();
    cards.forEach(function (c) {
      var chip = c.querySelector('[data-new-chip]');
      if (chip) chip.hidden = fresh.indexOf(c) === -1;
    });
    // Open on the tab that holds something new.
    if (fresh.length && window.bootstrap) {
      var pane = fresh[0].closest('.tab-pane');
      var tab = pane && modalEl.querySelector('[data-bs-target="#' + pane.id + '"]');
      if (tab) bootstrap.Tab.getOrCreateInstance(tab).show();
    }
  });

  modalEl.addEventListener('shown.bs.modal', function () {
    var seen = readSeen();
    cards.forEach(function (c) {
      var key = c.getAttribute('data-seen-key');
      if (seen.indexOf(key) === -1) seen.push(key);
    });
    writeSeen(seen);
    paintTrigger();
  });

  paintTrigger();

  // A pinned circular the student has not seen yet opens once by itself.
  var pinnedUnseen = unseenCards().some(function (c) { return c.hasAttribute('data-pinned'); });
  if (pinnedUnseen && window.bootstrap) {
    window.addEventListener('load', function () {
      setTimeout(function () {
        if (!document.querySelector('.modal.show')) bootstrap.Modal.getOrCreateInstance(modalEl).show();
      }, 900);
    });
  }
})();

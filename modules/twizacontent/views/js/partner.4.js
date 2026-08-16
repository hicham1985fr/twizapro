/**
 * TWIZA — « Devenir partenaire » page behaviour.
 *
 * Three small enhancements, all of them optional: with JavaScript off the
 * profile cards are still anchors to the form, the counter simply shows the
 * server-rendered figure, and the file field still says what it accepts.
 */
(function () {
  'use strict';

  var root = document.querySelector('.tw-pf');
  if (!root) {
    return;
  }

  /* ---- profile cards pick the matching option, then hand over the form ---- */
  var select = root.querySelector('#tw-pf-profile');
  var cards = root.querySelectorAll('[data-tw-profile]');

  function markActive(value) {
    Array.prototype.forEach.call(cards, function (card) {
      card.classList.toggle('is-active', card.getAttribute('data-tw-profile') === value && value !== '');
    });
  }

  if (select) {
    markActive(select.value);
    select.addEventListener('change', function () {
      markActive(select.value);
    });

    Array.prototype.forEach.call(cards, function (card) {
      card.addEventListener('click', function (e) {
        e.preventDefault();
        select.value = card.getAttribute('data-tw-profile');
        // Let anything else listening on the field (validation, our own
        // markActive) react exactly as if a person had used the dropdown.
        select.dispatchEvent(new Event('change', { bubbles: true }));

        var panel = document.getElementById('tw-pf-form');
        if (panel && typeof panel.scrollIntoView === 'function') {
          panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
        // Focusing straight away fights the smooth scroll on some browsers.
        window.setTimeout(function () {
          select.focus({ preventScroll: true });
        }, 350);
      });
    });
  }

  /* ------------------------- the 0/2000 counter --------------------------- */
  var textarea = root.querySelector('[data-tw-counter]');
  if (textarea) {
    var counter = document.getElementById(textarea.getAttribute('data-tw-counter'));
    var max = parseInt(textarea.getAttribute('maxlength'), 10) || 2000;
    if (counter) {
      var sync = function () {
        counter.textContent = textarea.value.length + '/' + max;
      };
      textarea.addEventListener('input', sync);
      sync();
    }
  }

  /* -------------------- the file field names its file --------------------- */
  var fileInput = root.querySelector('#tw-pf-doc');
  var fileLabel = root.querySelector('[data-tw-filelabel]');
  if (fileInput && fileLabel) {
    var fallback = fileLabel.getAttribute('data-tw-filedefault') || fileLabel.textContent;
    var box = fileInput.closest('.tw-pf__file');
    fileInput.addEventListener('change', function () {
      var picked = fileInput.files && fileInput.files.length ? fileInput.files[0].name : '';
      fileLabel.textContent = picked || fallback;
      if (box) {
        box.classList.toggle('has-file', picked !== '');
      }
    });
  }
})();

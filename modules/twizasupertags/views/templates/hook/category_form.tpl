{*
 * TWIZA Super Tags — in the category form, show only the tags the chosen
 * parent carries (all of them under the home or a container), and follow the parent
 * as it changes. A convenience: the save checks the rule again.
 *}
<script>
(function () {
  var data = {$st_script_data nofilter};
  var none = {$st_script_none|json_encode nofilter};

  function boxes() {
    return document.querySelectorAll('.tw-supertags-field input[type="checkbox"]');
  }
  function parentId() {
    var checked = document.querySelector('input[type="radio"][name$="[id_parent]"]:checked');
    return checked ? parseInt(checked.value, 10) : 0;
  }
  function allowed(idParent) {
    if (data.tops.indexOf(idParent) !== -1) { return data.all; }
    return data.carried[idParent] || [];
  }
  function apply() {
    var list = boxes();
    if (!list.length) { return; }
    var ok = allowed(parentId()).map(String), shown = 0;
    list.forEach(function (box) {
      var row = box.closest('.form-check') || box.parentNode;
      var yes = ok.indexOf(String(box.value)) !== -1;
      if (!yes) { box.checked = false; }
      box.disabled = !yes;
      row.style.display = yes ? '' : 'none';
      shown += yes ? 1 : 0;
    });
    var field = document.querySelector('.tw-supertags-field');
    var note = document.getElementById('tw-supertags-none');
    if (!note && field) {
      note = document.createElement('p');
      note.id = 'tw-supertags-none';
      note.className = 'text-muted small';
      note.textContent = none;
      field.appendChild(note);
    }
    if (note) { note.style.display = shown ? 'none' : ''; }
  }
  document.addEventListener('change', function (e) {
    if (e.target && e.target.matches && e.target.matches('input[type="radio"][name$="[id_parent]"]')) { apply(); }
  });
  if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', apply); } else { apply(); }
  window.setTimeout(apply, 800);
})();
</script>

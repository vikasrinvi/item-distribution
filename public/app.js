// No libraries. Everything still works without this file; it only makes entry quicker and safer.
(function () {
  'use strict';
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const fmt = n => { const [i, d] = String(Math.round(n * 100) / 100).split('.'); return (i.length > 3 ? i.slice(0, -3).replace(/\B(?=(\d\d)+$)/g, ',') + ',' + i.slice(-3) : i) + (d ? '.' + d : ''); };

  $$('[data-auto-submit]').forEach(e => e.addEventListener('change', () => e.form.requestSubmit()));

  // Menus close when another opens, on Escape, and on a click elsewhere
  const drops = $$('.bar .drop');
  drops.forEach(d => d.addEventListener('toggle', () => { if (d.open) drops.forEach(o => { if (o !== d) o.open = false; }); }));
  document.addEventListener('click', e => drops.forEach(d => { if (!d.contains(e.target)) d.open = false; }));
  document.addEventListener('keydown', e => { if (e.key === 'Escape') drops.forEach(d => { if (d.open) { d.open = false; d.querySelector('summary').focus(); } }); });

  // Chart values under the pointer or finger
  if ($$('[data-tip]').length) {
    const tip = document.createElement('div'); tip.className = 'tip'; tip.hidden = true; document.body.append(tip);
    const show = e => {
      const m = e.target.closest && e.target.closest('[data-tip]');
      tip.hidden = !m; if (!m) return;
      tip.textContent = m.dataset.tip;
      const w = tip.offsetWidth, x = Math.min(Math.max(8, e.clientX - w / 2), innerWidth - w - 8);
      tip.style.left = x + 'px'; tip.style.top = Math.max(8, e.clientY - tip.offsetHeight - 14) + 'px';
    };
    document.addEventListener('pointermove', show); document.addEventListener('pointerdown', show);
  }

  $$('[data-tick-all]').forEach(b => b.addEventListener('click', () => {
    const boxes = $$('input[type=checkbox]:not([disabled])', b.closest('fieldset')), on = boxes.some(x => !x.checked);
    boxes.forEach(x => { x.checked = on; });
  }));

  // User form: PIN or password by role, item ticks by department
  const roles = $$('input[name=role_id]');
  if (roles.length) {
    const sync = () => {
      const r = roles.find(x => x.checked), home = r ? r.dataset.home : '', all = r && r.dataset.all === '1';
      $$('[data-home-only]').forEach(e => { e.hidden = e.dataset.homeOnly !== home; $$('input', e).forEach(i => { i.disabled = e.hidden; }); });
      document.querySelector('[data-sees-all]').hidden = !all; document.querySelector('[data-pick-scope]').hidden = all;
      const some = document.querySelector('[name=all_items][value="0"]').checked;
      $$('[data-dept]').forEach(f => { const on = document.querySelector(`[name="departments[]"][value="${f.dataset.dept}"]`).checked; f.hidden = !on; $$('input', f).forEach(i => { i.disabled = !on || !some; }); });
    };
    document.addEventListener('change', sync); setTimeout(sync, 0);
  }

  // Empty choices are not sent, which keeps report links short
  const build = document.getElementById('build');
  if (build) build.addEventListener('submit', () => $$('select,input', build).forEach(i => { if (!i.value) i.disabled = true; }));

  // Forms that ask once more before they go
  $$('form[data-ask]').forEach(f => f.addEventListener('submit', e => { if (!confirm(f.dataset.ask)) e.preventDefault(); }));

  // Never send the same form twice
  document.addEventListener('submit', e => setTimeout(() => { if (!e.defaultPrevented) $$('button', e.target).forEach(b => { b.disabled = true; }); }, 0));
  window.addEventListener('pageshow', () => $$('button[disabled]').forEach(b => { b.disabled = false; }));

  // Show fields that depend on a choice
  const syncShow = () => $$('[data-show-when]').forEach(e => {
    const [name, value] = e.dataset.showWhen.split('=');
    const on = document.querySelector(`[name="${name}"]:checked`);
    e.hidden = !(on && value.split(',').includes(on.value));
    $$('input,select', e).forEach(i => { i.disabled = e.hidden; });
  });
  document.addEventListener('change', syncShow); syncShow();

  // The browser may show month first, so the date is also written in words
  $$('main form:not(.filters) input[type=date]').forEach(d => {
    const w = document.createElement('span'); w.className = 'hint'; d.after(w);
    const say = () => { w.textContent = d.value ? new Date(d.value + 'T12:00').toLocaleDateString(document.documentElement.lang + '-IN', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' }) : ''; };
    d.addEventListener('input', say); say();
  });

  const form = document.querySelector('form[data-entry]');
  if (!form) return;
  const out = form.dataset.entry === 'out';
  const rows = $$('.item', form);
  const qty = r => parseFloat(r.querySelector('[data-qty]').value) || 0;

  const check = r => {
    const q = qty(r), have = r.dataset.have === '' ? Infinity : parseFloat(r.dataset.have);
    const over = out && q > have;
    r.classList.toggle('on', q > 0 && !over);
    r.classList.toggle('over', over);
    const w = r.querySelector('.wrong');
    if (w) w.hidden = !over;
    return !over;
  };
  rows.forEach(r => {
    const c = r.querySelector('[data-cartons]'), q = r.querySelector('[data-qty]');
    if (c) c.addEventListener('input', () => { q.value = c.value ? Math.round(c.value * r.dataset.pack) : ''; check(r); });
    q.addEventListener('input', () => check(r));
    check(r);
  });
  // A mouse wheel must not change a quantity by accident
  form.addEventListener('wheel', () => { if (document.activeElement.type === 'number') document.activeElement.blur(); }, { passive: true });

  const find = form.querySelector('[data-find]');
  if (find) find.addEventListener('input', () => {
    const s = find.value.trim().toLowerCase();
    rows.forEach(r => { r.hidden = !r.dataset.name.includes(s) && qty(r) === 0; });
    $$('.pick section', form).forEach(g => { g.hidden = !$$('.item', g).some(r => !r.hidden); });
  });

  const box = document.querySelector('dialog[data-summary]');
  let sure = false;
  form.addEventListener('submit', e => {
    if (sure || !box || !box.showModal) return;
    e.preventDefault();
    const bad = rows.find(r => !check(r));
    if (bad) { bad.hidden = false; bad.querySelector('[data-qty]').focus(); return; }
    const list = box.querySelector('dl');
    list.replaceChildren();
    rows.filter(r => qty(r) > 0).forEach(r => {
      const d = document.createElement('div'), t = document.createElement('dt'), v = document.createElement('dd');
      t.textContent = r.querySelector('b').textContent; v.textContent = fmt(qty(r)); d.append(t, v); list.append(d);
    });
    if (!list.children.length) { const p = form.querySelector('[data-none]'); p.hidden = false; p.scrollIntoView({ block: 'center' }); return; }
    const to = form.querySelector('[data-where]:not([disabled])');
    box.querySelector('[data-to]').textContent = to && to.selectedOptions && to.value ? to.selectedOptions[0].textContent.trim() : '';
    const yes = box.querySelector('[data-yes]');
    yes.onclick = () => { sure = true; box.close(); form.requestSubmit(e.submitter || undefined); };
    box.showModal(); yes.focus();
  });
})();

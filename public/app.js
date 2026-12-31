// No libraries. Everything still works without this file; it only makes entry quicker and safer.
(function () {
  'use strict';
  const $$ = (s, r) => Array.from((r || document).querySelectorAll(s));
  const fmt = n => { const [i, d] = String(Math.round(n * 100) / 100).split('.'); return (i.length > 3 ? i.slice(0, -3).replace(/\B(?=(\d\d)+$)/g, ',') + ',' + i.slice(-3) : i) + (d ? '.' + d : ''); };

  // Type-to-find list under a box. Options: { name, find }. Every typed word must occur, in any order.
  let openList = null;
  window.combo = function (input, options, onPick, fresh) {
    const close = () => { if (openList && openList.input === input) window.combo.close(); };
    const draw = all => {
      const words = all ? [] : input.value.trim().toLowerCase().split(/\s+/).filter(Boolean);
      const hits = options().filter(o => words.every(w => (o.find || o.name.toLowerCase()).includes(w))).slice(0, 60), typed = input.value.trim().replace(/\s+/g, ' ');
      if (fresh && !all && typed && !options().some(o => o.name.toLowerCase() === typed.toLowerCase())) hits.push({ name: typed, label: fresh.replace(':name', typed) });
      window.combo.close();
      if (!hits.length) return;
      const box = document.createElement('div'); box.className = 'found'; box.setAttribute('role', 'listbox');
      hits.forEach(o => {
        const d = document.createElement('div'); d.textContent = o.label || o.name; d.setAttribute('role', 'option');
        d.addEventListener('mousedown', e => { e.preventDefault(); pick(o); });
        box.append(d);
      });
      (input.closest('dialog') || document.body).append(box);
      openList = { input, box, hits, at: -1 };
      input.setAttribute('aria-expanded', 'true');
      place(); if (words.length) move(0);
    };
    const place = () => {
      const r = input.getBoundingClientRect(), b = openList.box, below = innerHeight - r.bottom;
      b.style.left = Math.max(6, Math.min(r.left, innerWidth - Math.max(r.width, 260) - 6)) + 'px'; b.style.minWidth = Math.max(r.width, 260) + 'px';
      b.style.maxHeight = Math.max(140, Math.min(320, Math.max(below, r.top) - 12)) + 'px';
      if (below < 200 && r.top > below) { b.style.top = 'auto'; b.style.bottom = innerHeight - r.top + 2 + 'px'; } else b.style.top = r.bottom + 2 + 'px';
    };
    const move = n => {
      const k = openList.box.children; if (openList.at >= 0) k[openList.at].classList.remove('on');
      openList.at = (n + k.length) % k.length; k[openList.at].classList.add('on'); k[openList.at].scrollIntoView({ block: 'nearest' });
    };
    const pick = o => { input.value = o.name; close(); onPick(o); };
    input.setAttribute('role', 'combobox'); input.setAttribute('aria-autocomplete', 'list'); input.autocomplete = 'off';
    input.addEventListener('input', () => draw());
    input.addEventListener('click', () => { if (!openList || openList.input !== input) draw(true); });
    input.addEventListener('blur', close);
    input.addEventListener('keydown', e => {
      const mine = openList && openList.input === input;
      if (e.key === 'Escape' && mine) { e.preventDefault(); close(); }
      else if (e.key === 'ArrowDown' && (mine || e.altKey || !input.closest('.grid'))) { e.preventDefault(); if (mine) move(openList.at + 1); else draw(true); }
      else if (e.key === 'ArrowUp' && mine) { e.preventDefault(); move(openList.at - 1); }
      else if ((e.key === 'Enter' || e.key === 'Tab') && mine && openList.at >= 0) { if (e.key === 'Enter' && !input.closest('.grid')) e.preventDefault(); pick(openList.hits[openList.at]); }
    });
  };
  window.combo.close = () => { if (openList) { openList.box.remove(); openList.input.setAttribute('aria-expanded', 'false'); openList = null; } };
  document.addEventListener('scroll', e => { if (openList && !openList.box.contains(e.target)) window.combo.close(); }, true);
  window.addEventListener('resize', () => window.combo.close());

  // Long lists become type-to-find boxes; the list itself stays underneath and is what gets sent
  $$('select[data-search]').forEach(s => {
    const i = document.createElement('input'), all = Array.from(s.options), blank = all.find(o => !o.value);
    i.type = 'text'; i.id = s.id; s.removeAttribute('id'); s.hidden = true; i.placeholder = blank ? blank.textContent.trim() : '';
    if (s.required) { s.required = false; i.required = true; }
    const seen = new Set(), opts = all.filter(o => o.value && !seen.has(o.value) && seen.add(o.value)).map(o => ({ name: o.textContent.trim(), find: (o.dataset.find || o.textContent).trim().toLowerCase(), value: o.value }));
    const sync = () => { const o = s.selectedOptions[0]; i.value = o && o.value ? o.textContent.trim() : ''; };
    const set = v => { s.value = v; sync(); s.dispatchEvent(new Event('change', { bubbles: true })); };
    window.combo(i, () => opts, o => set(o.value));
    // Leaving the box with half a name keeps the earlier choice; an empty box means "all"
    i.addEventListener('change', e => { e.stopPropagation(); const t = i.value.trim().toLowerCase(), o = opts.find(x => x.name.toLowerCase() === t); if (!t) set(''); else if (o) set(o.value); else sync(); });
    s.after(i); sync();
  });

  // A year and typed dates exclude each other, so the last one chosen counts
  $$('form').forEach(f => {
    const y = f.querySelector('select[name=fy]'), d = $$('input[name=from],input[name=to]', f);
    if (!y || !d.length) return;
    y.addEventListener('change', () => { if (y.value) d.forEach(x => { x.value = ''; }); });
    d.forEach(x => x.addEventListener('change', () => { if (x.value) y.value = ''; }));
  });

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
      if (tip.shown !== m) {
        tip.shown = m; tip.textContent = '';
        m.dataset.tip.split('\n').forEach((l, i) => {
          const d = document.createElement(i ? 'div' : 'b'), c = l.match(/^(#[0-9a-f]{6}) (.*)$/i);
          if (c) { const s = document.createElement('i'); s.style.background = c[1]; d.append(s, c[2]); } else d.textContent = l;
          tip.append(d);
        });
      }
      const w = tip.offsetWidth, x = Math.min(Math.max(8, e.clientX - w / 2), innerWidth - w - 8);
      tip.style.left = x + 'px'; tip.style.top = Math.max(8, e.clientY - tip.offsetHeight - 14) + 'px';
    };
    document.addEventListener('pointermove', show); document.addEventListener('pointerdown', show);
    document.addEventListener('focusin', e => { const m = e.target.closest('[data-tip]'); if (m && m.matches(':focus-visible')) { const r = m.getBoundingClientRect(); show({ target: m, clientX: r.left + r.width / 2, clientY: r.top }); } });
    document.addEventListener('focusout', () => { tip.hidden = true; });
    // A name in the key lifts its own marks out of the chart
    $$('.key li[data-s]').forEach(li => {
      const box = li.closest('.chart'), on = v => $$('svg [data-s]', box).forEach(m => { m.style.opacity = v && m.dataset.s !== li.dataset.s ? .12 : ''; });
      li.addEventListener('pointerenter', () => on(true)); li.addEventListener('pointerleave', () => on(false));
    });
  }

  // Words in the guide
  const hq = document.querySelector('[data-helpfind]');
  if (hq) hq.addEventListener('input', () => {
    const w = hq.value.trim().toLowerCase().split(/\s+/).filter(Boolean); let n = 0;
    $$('.topic').forEach(t => { const on = w.every(x => t.textContent.toLowerCase().includes(x)); t.hidden = !on; if (on) n++; const a = document.querySelector(`.toc a[href="#${t.id}"]`); if (a) a.parentElement.hidden = !on; });
    document.querySelector('[data-nohelp]').hidden = n > 0;
  });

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

  // One more empty line when a saved entry is corrected
  const add = document.querySelector('[data-addline]');
  if (add) add.addEventListener('click', () => {
    const body = document.querySelector('[data-lines] tbody'), last = body.lastElementChild, tr = last.cloneNode(true), n = body.rows.length;
    $$('input,select', tr).forEach(i => { i.name = i.name.replace(/\[\d+\]/, '[' + n + ']'); i.value = ''; });
    tr.querySelector('b').textContent = add.dataset.new;
    body.append(tr); tr.querySelector('select').focus();
  });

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

  // Goods sent with an earlier date: only what was there then, and is not needed by later entries, can leave
  const date = form.querySelector('[name=issued_on]');
  if (out && date && form.dataset.available) {
    let asked = 0;
    const ask = () => {
      if (!/^20\d\d-/.test(date.value)) return;
      const n = ++asked, old = date.value < form.dataset.today;
      fetch(form.dataset.available + '?date=' + date.value, { headers: { Accept: 'application/json' } }).then(r => r.ok ? r.json() : Promise.reject()).then(all => {
        if (n !== asked) return;
        rows.forEach(r => {
          const x = all[r.dataset.id]; if (!x) return;
          r.dataset.have = x.q;
          const h = r.querySelector('.have'), w = r.querySelector('.wrong');
          if (h) h.textContent = (old ? form.dataset.sayday : form.dataset.say).replace(':n', x.text);
          if (w) w.textContent = form.dataset.sayonly.replace(':quantity', x.text);
          check(r);
        });
      }).catch(() => {}); // the server checks again when saving
    };
    date.addEventListener('change', ask);
    if (date.value !== form.dataset.today) ask();
  }

  // Year, then department, then its items; only the chosen items ask for a quantity
  const chooser = form.querySelector('[data-chooser]');
  if (chooser) {
    chooser.hidden = false;
    form.classList.add('choosing');
    const deps = $$('[data-cat]', chooser), chips = $$('[data-pick]', chooser), years = $$('[data-year]', chooser), none = form.querySelector('[data-nothing]');
    const yearBox = chooser.querySelector('[name=year]'), depBox = chooser.querySelector('[name=department_id]'), day = form.querySelector('[name=issued_on],[name=received_on]');
    yearBox.disabled = depBox.disabled = false;
    const rowOf = c => rows.find(r => r.dataset.id === c.dataset.pick);
    const show = () => {
      rows.forEach(r => { r.hidden = !r.picked; });
      $$('.pick section', form).forEach(g => { g.hidden = !$$('.item', g).some(r => !r.hidden); });
      none.hidden = rows.some(r => r.picked);
      chips.forEach(c => c.setAttribute('aria-pressed', !!rowOf(c).picked));
      deps.forEach(b => { b.dataset.n = chips.filter(c => c.dataset.of === b.dataset.cat && rowOf(c).picked).length || ''; });
    };
    const open = dep => {
      deps.forEach(b => b.setAttribute('aria-pressed', b.dataset.cat === dep));
      $$('[data-dep]', chooser).forEach(d => { d.hidden = d.dataset.dep !== dep; });
      chooser.querySelector('[data-items]').hidden = false;
      depBox.value = dep;
    };
    const setYear = y => {
      years.forEach(b => b.setAttribute('aria-pressed', b === y));
      yearBox.value = y.dataset.year; day.min = y.dataset.min; day.max = y.dataset.max;
      // Never guess a day in another year; the person chooses it
      if (day.value && (day.value < day.min || day.value > day.max)) { day.value = ''; ['input', 'change'].forEach(e => day.dispatchEvent(new Event(e, { bubbles: true }))); }
    };
    years.forEach(b => b.addEventListener('click', () => setYear(b)));
    const now = years.find(b => !b.disabled && (day.value ? b.dataset.min <= day.value && day.value <= b.dataset.max : b.dataset.year === yearBox.value)) || years.find(b => !b.disabled);
    if (now) setYear(now);
    deps.forEach(b => b.addEventListener('click', () => open(b.dataset.cat)));
    rows.forEach(r => { r.picked = qty(r) > 0; });
    chips.forEach(c => c.addEventListener('click', () => {
      const r = rowOf(c); r.picked = !r.picked;
      if (!r.picked) { $$('input', r).forEach(i => { i.value = ''; }); check(r); }
      show();
    }));
    const first = chips.find(c => rowOf(c).picked && c.dataset.of === depBox.value) || chips.find(c => rowOf(c).picked);
    if (first) open(first.dataset.of); else if (deps.length === 1) open(deps[0].dataset.cat);
    show();
  }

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
    const on = form.querySelector('[name=issued_on],[name=received_on]').value;
    box.querySelector('[data-when]').textContent = on ? new Date(on + 'T12:00').toLocaleDateString(document.documentElement.lang + '-IN', { day: 'numeric', month: 'long', year: 'numeric' }) : '';
    const yes = box.querySelector('[data-yes]');
    yes.onclick = () => { sure = true; box.close(); form.requestSubmit(e.submitter || undefined); };
    box.showModal(); yes.focus();
  });
})();

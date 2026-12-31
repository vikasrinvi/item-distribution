// Many items in one table: stock add, stock dispatch and direct donation. The server checks everything again.
(function () {
  'use strict';
  const D = JSON.parse(document.getElementById('bulkdata').textContent), S = D.say;
  const form = document.querySelector('[data-bulk]'), table = form.querySelector('.bulktable'), body = table.tBodies[0];
  const each = form.querySelector('[data-each]'), typeBox = form.elements.type, add = D.kind === 'add', out = D.kind === 'dispatch';
  const norm = s => String(s || '').trim().toLowerCase().normalize('NFC').replace(/\s+/g, ' ');
  const num = s => { const n = parseFloat(String(s).replace(/[, ]/g, '')); return isFinite(n) ? n : 0; };
  const fmt = window.fmtNumber;
  const items = new Map(D.items.map(i => [norm(i.name), i])), deps = new Map(D.departments.map(d => [d.id, d])), cats = new Map(D.categories.map(c => [c.id, c]));
  const byName = (list, name) => list.find(x => norm(x.name) === norm(name));
  const packs = D.items.some(i => i.pack);
  // Which boxes a row has. "own" ones appear only when the rows differ in date, party or place.
  const OWN = out ? ['date', 'place'] : add ? ['date', 'party', 'bill', 'bill_date'] : ['date', 'place', 'party'];
  const COLS = [...OWN, 'department', 'category', 'item', ...(packs ? ['cartons'] : []), 'quantity', ...(out ? [] : ['remark'])];
  const SENT = ['date', 'party', 'bill', 'bill_date', 'place', 'item', 'cartons', 'quantity', 'remark'];
  let have = new Map(D.items.map(i => [i.id, i.have])), dirty = false, asked = 0;

  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
  const cell = (tr, k) => tr.querySelector(`[data-k="${k}"]`);
  const val = (tr, k) => { const c = cell(tr, k); return c ? c.value.trim() : ''; };
  const itemOf = tr => items.get(norm(val(tr, 'item')));
  const used = tr => ['item', 'cartons', 'quantity', 'remark'].some(k => val(tr, k) !== '');
  const rows = () => Array.from(body.rows);
  const idle = tr => !!tr.dataset.listed && !val(tr, 'quantity') && !val(tr, 'cartons');

  // ---------- table head ----------
  const head = table.tHead.rows[0], line = ['no', ...COLS.flatMap(k => k === 'item' ? ['item', 'stock'] : [k]), 'act'];
  line.forEach(k => { const th = el('th', 'c-' + k + (OWN.includes(k) ? ' own' : '')); if (k === 'no' || k === 'act') th.append(el('span', 'sr', k === 'no' ? '#' : S.remove.replace(':n', ''))); else th.textContent = S[k]; head.append(th); });

  // ---------- lists that follow each other: department, category, item ----------
  const pickable = tr => {
    const d = byName(D.departments, val(tr, 'department')), c = byName(D.categories, val(tr, 'category'));
    return D.items.filter(i => (!d || i.deps.includes(d.id)) && (!c || i.cat === c.id));
  };
  const catsOf = tr => { const d = byName(D.departments, val(tr, 'department')); return D.categories.filter(c => D.items.some(i => i.cat === c.id && (!d || i.deps.includes(d.id)))); };
  const itemOption = i => ({ name: i.name, find: i.find, side: i.have === null ? '' : S.instock.replace(':n', fmt(have.get(i.id) || 0)), photo: i.photo, sub: deps.has(i.deps[0]) ? deps.get(i.deps[0]).name : '' });
  // While typing, an item is found in every department; opening the list shows only the chosen one.
  const itemList = tr => { const own = pickable(tr), typed = val(tr, 'item') && !itemOf(tr); return (typed ? [...own, ...D.items.filter(i => !own.includes(i))] : own).map(itemOption); };

  function addRow(data, wrong, after) {
    const tr = el('tr');
    line.forEach(k => {
      const td = el('td', 'c-' + k + (OWN.includes(k) ? ' own' : '')); tr.append(td);
      if (k === 'no' || k === 'stock') { if (k === 'stock') { td.dataset.label = S.stock; td.append(el('span', 'left')); } return; }
      if (k === 'act') {
        [['copy', 'copy', 'M16 16h24v26H16zM32 16V6H8v26h8'], ['x', 'remove', 'M12 12l24 24M36 12L12 36']].forEach(([cls, say, path]) => {
          const b = el('button', cls); b.type = 'button'; b.dataset.say = say; b.tabIndex = -1;
          b.innerHTML = `<svg viewBox="0 0 48 48" fill="none" stroke="currentColor" stroke-width="4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="${path}"/></svg>`;
          b.addEventListener('click', () => { if (say === 'copy') { const r = read(tr); r.quantity = r.cartons = ''; const n = addRow(r, null, tr); cell(n, 'quantity').focus(); } else { const near = tr.nextElementSibling || tr.previousElementSibling; tr.remove(); if (!body.rows.length) addRow(); if (near && near.isConnected) cell(near, 'item').focus(); } dirty = true; tidy(); });
          td.append(b);
        });
        return;
      }
      const i = el('input'); i.dataset.k = k; i.autocomplete = 'off'; td.dataset.label = S[k];
      if (k === 'date' || k === 'bill_date') { i.placeholder = S.day; i.inputMode = 'numeric'; }
      if (k === 'cartons' || k === 'quantity') { i.inputMode = 'decimal'; }
      if (k === 'item') { const pic = el('span', 'pic'); td.append(pic); }
      const v = (data && data[k]) || ''; i.value = k === 'date' || k === 'bill_date' ? nice(v) : v;
      const lists = { department: () => D.departments, category: () => catsOf(tr), item: () => itemList(tr), party: () => D.parties, place: () => D.places };
      if (lists[k]) { i.classList.add('pickbox'); if (k !== 'party' && k !== 'place') i.placeholder = S.choose; window.combo(i, lists[k], () => changed(i, true), k === 'party' && D.newParty ? S.newparty : k === 'place' && D.newPlace ? S.newplace : null); }
      if (k === 'quantity') { const wrap = el('span', 'withunit'); wrap.append(i, el('span', 'unit')); td.append(wrap); } else td.append(i);
    });
    if (after) after.after(tr); else body.append(tr);
    const it = itemOf(tr); if (it) belongs(tr, it);
    if (wrong) why(tr, wrong);
    show(tr);
    return tr;
  }

  // The department and category of an item fill themselves in
  function belongs(tr, it) {
    const d = byName(D.departments, val(tr, 'department'));
    if (!d || !it.deps.includes(d.id)) cell(tr, 'department').value = deps.has(it.deps[0]) ? deps.get(it.deps[0]).name : '';
    cell(tr, 'category').value = cats.get(it.cat).name;
  }
  function mark(i, text, bad) {
    const td = i.closest('td') || i.closest('[data-field]'); let m = td.querySelector('.say');
    td.classList.toggle('bad', !!text && !!bad); i.toggleAttribute('aria-invalid', !!text && !!bad);
    if (!text) { if (m) m.remove(); return; }
    if (!m) { m = el('small', 'say'); td.append(m); } m.textContent = text;
  }
  function why(tr, wrong) {
    Object.entries(wrong).forEach(([k, text]) => {
      const i = OWN.includes(k) && !each.checked ? form.elements[k] : cell(tr, k) || form.elements[k];
      if (i) mark(i, text, true);
    });
  }

  function show(tr) {
    const it = itemOf(tr), c = cell(tr, 'cartons'), pic = tr.querySelector('.pic');
    tr.querySelector('.unit').textContent = it ? it.unit : '';
    pic.replaceChildren(); pic.hidden = !(it && it.photo); if (it && it.photo) { const g = el('img'); g.src = it.photo; g.alt = ''; pic.append(g); }
    if (c) { c.disabled = !!it && !it.pack; if (c.disabled) c.value = ''; c.placeholder = it && it.pack ? '× ' + it.pack : ''; }
    ['party', 'place'].forEach(k => { const i = cell(tr, k); if (i) unknown(i, k); });
  }
  function unknown(i, k) {
    const list = k === 'party' ? D.parties : D.places, may = k === 'party' ? D.newParty : D.newPlace, v = i.value.trim();
    mark(i, v && !byName(list, v) ? (may ? S.new : S.none) : '', !may);
  }

  function tidy() {
    let n = 0, q = 0, short = 0; const sum = new Map();
    rows().forEach((tr, i) => {
      tr.cells[0].textContent = i + 1; tr.classList.toggle('used', used(tr));
      COLS.forEach(k => cell(tr, k).setAttribute('aria-label', S[k] + ' ' + (i + 1)));
      tr.querySelectorAll('.c-act button').forEach(b => { const t = S[b.dataset.say].replace(':n', i + 1); b.setAttribute('aria-label', t); b.title = t; });
      const it = itemOf(tr), a = num(val(tr, 'quantity')), left = tr.querySelector('.left'); left.textContent = ''; left.className = 'left'; tr.classList.remove('over');
      if (used(tr) && !idle(tr)) { n++; q += a; }
      if (!it || it.have === null) return;
      const before = have.get(it.id) || 0, so = (sum.get(it.id) || 0) + (D.kind === 'donate' ? 0 : a); sum.set(it.id, so);
      const after = add ? before + so : before - so;
      left.textContent = fmt(after);
      if (out && after < 0) { short++; tr.classList.add('over'); left.textContent = S.only.replace(':quantity', fmt(Math.max(0, before - so + a))); }
      else if (a && D.kind !== 'donate') left.classList.add('moved');
    });
    form.querySelector('[data-n]').textContent = n; form.querySelector('[data-q]').textContent = fmt(q);
    const s = form.querySelector('[data-short]'); s.hidden = !short; s.textContent = short ? S.short.replace(':n', short) : '';
  }

  const read = tr => { const r = {}; COLS.forEach(k => { r[k] = val(tr, k); }); return r; };

  // A new row goes on with the department, category, date, party and place of the row above
  function goOn(tr) {
    const up = tr.previousElementSibling; if (!up) return;
    const own = val(tr, 'party') && norm(val(tr, 'party')) !== norm(val(up, 'party'));
    [...OWN.filter(k => !(own && k !== 'date' && k !== 'place')), 'department', 'category'].forEach(k => { const c = cell(tr, k); if (c && !c.value.trim()) c.value = cell(up, k).value; });
  }

  function changed(i, picked) {
    const tr = i.closest('tr'), k = i.dataset.k; if (!tr) return;
    dirty = true; mark(i, '');
    if (k === 'date' || k === 'bill_date') { i.value = nice(i.value); mark(i, i.value && !day(i.value) ? S.baddate : '', true); }
    if (k === 'department' || k === 'category') {
      const list = k === 'department' ? D.departments : D.categories, hit = byName(list, i.value);
      i.value = hit ? hit.name : '';
      if (k === 'department') { const c = catsOf(tr), now = byName(c, val(tr, 'category')); if (!now) cell(tr, 'category').value = hit && c.length === 1 ? c[0].name : ''; }
      const it = itemOf(tr); if (it && !pickable(tr).includes(it)) { cell(tr, 'item').value = ''; }
      const only = pickable(tr); if (picked && hit && only.length === 1 && !val(tr, 'item')) { cell(tr, 'item').value = only[0].name; mark(cell(tr, 'item'), ''); }
    }
    if (k === 'item' && i.value.trim()) { const it = itemOf(tr); if (it) { i.value = it.name; belongs(tr, it); goOn(tr); } else mark(i, S.none, true); }
    if (k === 'cartons' || k === 'item') { const it = itemOf(tr), c = num(val(tr, 'cartons')); if (it && it.pack && c && (k === 'cartons' || !val(tr, 'quantity'))) { cell(tr, 'quantity').value = Math.round(c * it.pack); mark(cell(tr, 'quantity'), ''); } }
    show(tr);
    if (!tr.nextElementSibling && val(tr, 'item')) { const n = addRow(); goOn(n); }
    tidy();
  }
  body.addEventListener('change', e => { if (e.target.dataset.k) changed(e.target); });
  body.addEventListener('input', e => { dirty = true; if (e.target.dataset.k === 'cartons') changed(e.target); else if (e.target.dataset.k === 'quantity') { mark(e.target, ''); tidy(); } });
  body.addEventListener('focusin', e => { if (e.target.select && e.target.value) { const i = e.target, had = i.value; setTimeout(() => { if (document.activeElement === i && i.value === had) i.select(); }, 0); } });

  // Enter goes to the next box that still matters: item, cartons or quantity, then the next row
  const go = (i, open) => { i.focus(); if (open && !i.value) i.click(); };
  body.addEventListener('keydown', e => {
    const i = e.target, k = i.dataset && i.dataset.k; if (!k || e.defaultPrevented) return;
    const tr = i.closest('tr');
    if (e.key === 'Enter') {
      e.preventDefault(); changed(i, true);
      if (k === 'quantity' || k === 'remark') { const n = tr.nextElementSibling || addRow(); goOn(n); tidy(); go(cell(n, 'item'), true); return; }
      const seen = Array.from(tr.querySelectorAll('input:not([disabled])')).filter(x => x.offsetParent), at = seen.indexOf(i);
      const next = seen.slice(at + 1).find(x => ['department', 'category', 'item'].includes(x.dataset.k) ? !x.value : true) || seen[at + 1];
      if (next) go(next, next.classList.contains('pickbox'));
    } else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
      const to = e.key === 'ArrowDown' ? tr.nextElementSibling : tr.previousElementSibling;
      if (to) { e.preventDefault(); cell(to, k).focus(); }
    }
  });

  // ---------- dates ----------
  // Dates copied from Excel come as 05/12/2026, 5-Dec-26 or 2026-12-05
  function day(s) {
    s = String(s).trim(); let m;
    const iso = (y, mo, d) => { y = +y < 100 ? 2000 + +y : +y; const t = new Date(Date.UTC(y, mo - 1, d)); return t.getUTCMonth() === mo - 1 && t.getUTCDate() === +d ? t.toISOString().slice(0, 10) : ''; };
    if ((m = s.match(/^(\d{4})-(\d\d?)-(\d\d?)$/))) return iso(m[1], +m[2], m[3]);
    if ((m = s.match(/^(\d\d?)[\/.\- ](\d\d?)[\/.\- ](\d{2}|\d{4})$/))) return iso(m[3], +m[2], m[1]);
    if ((m = s.match(/^(\d\d?)[\/.\- ](\d\d?)$/))) { const y = +D.today.slice(0, 4), t = iso(y, +m[2], m[1]); return t > D.today ? iso(y - 1, +m[2], m[1]) : t; }
    if ((m = s.match(/^(\d\d?)[\/.\- ]([a-z]{3})[a-z]*[\/.\-, ]+(\d{2}|\d{4})$/i))) { const n = 'janfebmaraprmayjunjulaugsepoctnovdec'.indexOf(m[2].toLowerCase()); return n >= 0 && n % 3 === 0 ? iso(m[3], n / 3 + 1, m[1]) : ''; }
    return '';
  }
  // Always shown as DD-MM-YYYY, whatever the computer's own setting is
  function nice(s) { const d = day(s); return d ? d.split('-').reverse().join('-') : String(s).trim(); }

  // ---------- rows pasted from Excel ----------
  body.addEventListener('paste', e => {
    const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\r/g, '').replace(/\n$/, '');
    if (!e.target.dataset.k || !/[\t\n]/.test(text)) return;
    e.preventDefault(); window.combo.close();
    const cols = COLS.filter(k => each.checked || !OWN.includes(k)), at = cols.indexOf(e.target.dataset.k); let tr = e.target.closest('tr');
    text.split('\n').forEach((l, n) => {
      if (n) tr = tr.nextElementSibling || addRow();
      l.split('\t').forEach((v, c) => {
        const k = cols[at + c]; if (!k) return;
        const i = cell(tr, k); v = v.trim(); i.disabled = false; mark(i, '');
        i.value = k === 'date' || k === 'bill_date' ? nice(v) : k === 'cartons' || k === 'quantity' ? v.replace(/[, ]/g, '') : v;
        if ((k === 'date' || k === 'bill_date') && i.value && !day(i.value)) mark(i, S.baddate, true);
      });
      const it = itemOf(tr), c = num(val(tr, 'cartons'));
      if (it) belongs(tr, it); else if (val(tr, 'item')) mark(cell(tr, 'item'), S.none, true);
      if (it && it.pack && c && !val(tr, 'quantity')) cell(tr, 'quantity').value = Math.round(c * it.pack);
      show(tr);
    });
    if (used(body.lastElementChild)) addRow();
    dirty = true; tidy();
  });

  // ---------- what counts for all rows ----------
  form.querySelectorAll('[data-list]').forEach(i => {
    const k = i.name, list = D[i.dataset.list], may = k === 'party' ? D.newParty : D.newPlace;
    i.classList.add('typed');
    window.combo(i, () => list, () => unknown(i, k), may ? (k === 'party' ? S.newparty : S.newplace) : null);
    i.addEventListener('change', () => unknown(i, k));
  });
  const heading = () => {
    table.classList.toggle('each', each.checked);
    const opening = typeBox && typeBox.value === 'opening';
    form.querySelectorAll('[data-bill]').forEach(p => { p.hidden = !!opening; });
    table.classList.toggle('nobill', !!opening);
  };
  each.addEventListener('change', () => {
    heading();
    // The first row starts with what stands above the table
    if (each.checked) { const tr = body.rows[0]; OWN.forEach(k => { const c = cell(tr, k), h = form.elements[k]; if (c && h && !c.value) c.value = k === 'date' || k === 'bill_date' ? nice(h.value) : h.value; }); rows().slice(1).filter(used).forEach(goOn); rows().forEach(show); }
  });
  if (typeBox) typeBox.addEventListener('change', heading);

  // What can leave depends on the date
  const ask = () => {
    if (!out || !form.elements.date.value) return;
    const n = ++asked;
    fetch(D.available + '?date=' + form.elements.date.value, { headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(r => r.ok ? r.json() : Promise.reject()).then(j => {
      if (n !== asked) return; Object.entries(j).forEach(([id, x]) => have.set(+id, x.q)); tidy();
    }).catch(() => {});
  };
  form.elements.date.addEventListener('change', () => { mark(form.elements.date, ''); ask(); });

  form.querySelector('[data-more]').addEventListener('click', () => { const last = body.lastElementChild, tr = last && !used(last) ? last : addRow(); goOn(tr); tidy(); go(cell(tr, 'item'), true); });
  const whole = form.querySelector('[data-whole]'); whole.classList.add('typed');
  window.combo(whole, () => D.departments.map(d => ({ name: d.name, find: d.find, side: String(D.items.filter(i => i.deps.includes(d.id)).length) })), o => {
    const d = byName(D.departments, o.name), have = new Set(rows().map(itemOf).filter(Boolean).map(i => i.id)); let first = null;
    rows().filter(tr => !used(tr)).forEach(tr => tr.remove());
    D.items.filter(i => i.deps.includes(d.id) && !have.has(i.id)).forEach(i => { const tr = addRow({ department: d.name, item: i.name }); tr.dataset.listed = '1'; goOn(tr); first = first || tr; });
    if (!body.rows.length) addRow();
    whole.value = ''; dirty = true; tidy(); if (first) cell(first, 'quantity').focus();
  });
  whole.addEventListener('change', e => e.stopPropagation());
  whole.addEventListener('blur', () => { whole.value = ''; });

  // ---------- saving ----------
  const error = form.querySelector('[data-error]'), save = form.querySelector('[data-save]'), saveText = save.textContent;
  const tell = text => { error.textContent = text; error.hidden = !text; if (text) error.scrollIntoView({ block: 'center', behavior: 'smooth' }); };
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.matches('input') && !e.target.closest('tbody')) e.preventDefault(); });
  form.addEventListener('submit', e => {
    // An item that came with its whole department and got no quantity was only listed
    const full = rows().filter(tr => used(tr) && !idle(tr));
    form.elements.rows.value = JSON.stringify(full.map(tr => {
      const r = {}; SENT.forEach(k => { r[k] = OWN.includes(k) && !each.checked ? '' : val(tr, k); });
      ['date', 'bill_date'].forEach(k => { r[k] = day(r[k]) || r[k]; }); r.cartons = r.cartons.replace(/[, ]/g, ''); r.quantity = r.quantity.replace(/[, ]/g, ''); return r;
    }));
    e.preventDefault(); if (save.disabled) return;
    save.disabled = true; save.textContent = S.saving; tell('');
    body.querySelectorAll('.bad').forEach(td => { const i = td.querySelector('input'); if (i) mark(i, ''); });
    fetch(form.action, { method: 'POST', body: new FormData(form), headers: { Accept: 'application/json' }, credentials: 'same-origin' }).then(async r => {
      if (r.status === 419) { dirty = false; location.reload(); return; }
      const j = await r.json().catch(() => ({}));
      if (r.ok && j.url) { dirty = false; location.href = j.url; return; }
      save.disabled = false; save.textContent = saveText;
      if (j.wrong) Object.entries(j.wrong).forEach(([n, w]) => full[n] && why(full[n], w));
      if (j.errors) Object.entries(j.errors).forEach(([k, m]) => { const i = form.elements[k]; if (i && i.closest && i.closest('[data-field]')) mark(i, m[0], true); });
      if (j.repeat) form.querySelector('[data-repeat]').hidden = false;
      tell(j.error || (j.errors ? Object.values(j.errors).map(m => m[0]).join(' ') : r.status === 413 ? S.big : S.failed));
      const bad = form.querySelector('.bad input'); if (bad) bad.focus({ preventScroll: true });
    }).catch(() => { save.disabled = false; save.textContent = saveText; tell(S.failed); });
  });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = S.leave; } });

  // ---------- start ----------
  if (D.rows.some(r => OWN.some(k => r[k]))) each.checked = true;
  heading();
  D.rows.forEach((r, i) => addRow(r, D.wrong[i]));
  if (!D.rows.length) addRow();
  while (body.rows.length < (innerWidth > 820 ? 5 : 1)) addRow();
  form.querySelectorAll('[data-list]').forEach(i => unknown(i, i.name));
  dirty = D.rows.length > 0; tidy(); ask();
})();

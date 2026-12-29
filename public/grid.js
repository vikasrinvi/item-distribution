// Typing many receipts at once, like a spreadsheet. The server checks everything again.
(function () {
  'use strict';
  const D = JSON.parse(document.getElementById('griddata').textContent);
  const body = document.querySelector('[data-grid] tbody'), form = document.getElementById('gridform');
  const COLS = ['date', 'party', 'bill', 'bill_date', 'item', 'cartons', 'quantity', 'remark'];
  const heads = Array.from(document.querySelectorAll('[data-grid] thead th')).map(t => t.textContent.trim());
  const label = { date: heads[1], party: heads[2], bill: heads[3], bill_date: heads[4], item: heads[5], cartons: heads[6], quantity: heads[7], remark: heads[9] };
  const norm = s => s.trim().toLowerCase().replace(/\s+/g, ' ');
  const byName = list => { const m = new Map(); list.forEach(x => m.set(norm(x.name), x)); return m; };
  const items = byName(D.items), parties = byName(D.parties);
  let dirty = false;

  const cell = (tr, k) => tr.querySelector(`[data-k="${k}"]`);
  const val = (tr, k) => cell(tr, k).value.trim();
  const used = tr => COLS.some(k => k !== 'date' && val(tr, k) !== '');
  const num = s => { const n = parseFloat(String(s).replace(/[, ]/g, '')); return isFinite(n) ? n : 0; };

  function add(data, wrong) {
    const tr = document.createElement('tr'), no = document.createElement('td');
    no.className = 'no'; tr.append(no);
    COLS.forEach(k => {
      const td = document.createElement('td'), i = document.createElement('input');
      td.className = 'c-' + k; i.dataset.k = k; i.autocomplete = 'off';
      if (k === 'date' || k === 'bill_date') { i.placeholder = D.say.day; i.inputMode = 'numeric'; }
      if (k === 'cartons' || k === 'quantity') i.inputMode = 'decimal';
      i.value = (data && data[k]) || '';
      if (k === 'date' || k === 'bill_date') i.value = nice(i.value);
      if (k === 'item' || k === 'party') { i.setAttribute('role', 'combobox'); window.combo(i, () => k === 'item' ? D.items : D.parties, () => changed(i), k === 'party' && D.newParty ? D.say.add : null); }
      td.append(i);
      if (wrong && wrong[k]) { const p = document.createElement('small'); p.className = 'why'; p.textContent = wrong[k]; td.append(p); td.classList.add('bad'); }
      tr.append(td);
      if (k === 'quantity') { const u = document.createElement('td'); u.className = 'unit'; tr.append(u); }
    });
    const x = document.createElement('td'), b = document.createElement('button');
    b.type = 'button'; b.className = 'x'; b.textContent = '×'; b.tabIndex = -1; x.append(b); tr.append(x);
    b.addEventListener('click', () => { tr.remove(); dirty = true; if (!body.rows.length) add(); tidy(); });
    body.append(tr);
    show(tr);
    return tr;
  }

  function show(tr) {
    const it = items.get(norm(val(tr, 'item'))), c = cell(tr, 'cartons');
    tr.querySelector('.unit').textContent = it ? it.unit : '';
    c.disabled = !!it && !it.pack; if (c.disabled) c.value = '';
    const pt = val(tr, 'party'), tdp = cell(tr, 'party').parentElement, tdi = cell(tr, 'item').parentElement;
    mark(tdp, pt && !parties.has(norm(pt)) ? (D.newParty ? D.say.new : D.say.none) : '', !D.newParty);
    mark(tdi, val(tr, 'item') && !it && !tdi.querySelector('.why:not(.note)') ? D.say.none : '', true);
  }
  function mark(td, text, bad) {
    let m = td.querySelector('.note');
    if (!text) { if (m) m.remove(); return; }
    if (!m) { m = document.createElement('small'); td.append(m); }
    m.className = 'note' + (bad ? ' why' : ''); m.textContent = text;
  }

  function tidy() {
    let n = 0, q = 0;
    Array.from(body.rows).forEach((tr, i) => {
      tr.cells[0].textContent = i + 1;
      COLS.forEach(k => cell(tr, k).setAttribute('aria-label', label[k] + ' ' + (i + 1)));
      tr.querySelector('.x').setAttribute('aria-label', D.say.remove.replace(':n', i + 1));
      if (used(tr)) { n++; q += num(val(tr, 'quantity')); }
    });
    document.querySelector('[data-sum]').textContent = n ? D.say.sum.replace(':n', n).replace(':q', (Math.round(q * 100) / 100).toLocaleString('en-IN')) : '';
  }

  function fromAbove(tr) {
    const up = tr.previousElementSibling; if (!up) return;
    // A new party starts a new bill, so its bill is not copied from the row above.
    const own = val(tr, 'party') && norm(val(tr, 'party')) !== norm(val(up, 'party')) || val(tr, 'bill') && norm(val(tr, 'bill')) !== norm(val(up, 'bill'));
    (own ? ['date'] : ['date', 'party', 'bill', 'bill_date']).forEach(k => { if (!val(tr, k)) cell(tr, k).value = cell(up, k).value; });
  }

  function changed(i) {
    const tr = i.closest('tr'), k = i.dataset.k; if (!tr) return;
    dirty = true;
    if (k === 'date' || k === 'bill_date') { i.value = nice(i.value); mark(i.parentElement, i.value && !day(i.value) ? D.say.baddate : '', true); }
    i.parentElement.classList.remove('bad'); i.parentElement.querySelectorAll('.why:not(.note)').forEach(e => e.remove());
    if (k === 'item' && val(tr, 'item')) fromAbove(tr);
    if (k === 'cartons' || k === 'item') { const it = items.get(norm(val(tr, 'item'))), c = num(val(tr, 'cartons')); if (it && it.pack && c && (k === 'cartons' || !val(tr, 'quantity'))) cell(tr, 'quantity').value = Math.round(c * it.pack); }
    show(tr);
    if (!tr.nextElementSibling && used(tr)) add();
    tidy();
  }
  body.addEventListener('change', e => changed(e.target));
  body.addEventListener('input', e => { if (e.target.dataset.k === 'cartons') changed(e.target); else { dirty = true; tidy(); } });

  const boxes = () => Array.from(body.querySelectorAll('input:not([disabled])'));
  body.addEventListener('keydown', e => {
    const i = e.target; if (!i.dataset || !i.dataset.k || e.defaultPrevented) return;
    const tr = i.closest('tr');
    if (e.key === 'Enter') {
      e.preventDefault(); changed(i);
      const all = boxes();
      // Enter in a filled row's last box, or in Quantity with nothing left to say, starts the next item.
      const next = i.dataset.k === 'remark' && tr.nextElementSibling ? cell(tr.nextElementSibling, 'item') : all[all.indexOf(i) + (e.shiftKey ? -1 : 1)];
      if (next) { next.focus(); next.select(); }
    } else if ((e.key === 'ArrowDown' || e.key === 'ArrowUp')) {
      const to = e.key === 'ArrowDown' ? tr.nextElementSibling : tr.previousElementSibling;
      if (to) { e.preventDefault(); const c = cell(to, i.dataset.k); c.focus(); c.select && c.select(); }
    }
  });

  // Dates copied from Excel come as 05/12/2026, 5-Dec-26 or 2026-12-05
  function day(s) {
    s = s.trim(); let m;
    const iso = (y, mo, d) => { y = +y < 100 ? 2000 + +y : +y; const t = new Date(Date.UTC(y, mo - 1, d)); return t.getUTCMonth() === mo - 1 && t.getUTCDate() === +d ? t.toISOString().slice(0, 10) : ''; };
    if ((m = s.match(/^(\d{4})-(\d\d?)-(\d\d?)$/))) return iso(m[1], +m[2], m[3]);
    if ((m = s.match(/^(\d\d?)[\/.\- ](\d\d?)[\/.\- ](\d{2}|\d{4})$/))) return iso(m[3], +m[2], m[1]);
    if ((m = s.match(/^(\d\d?)[\/.\- ](\d\d?)$/))) { const y = +D.today.slice(0, 4), t = iso(y, +m[2], m[1]); return t > D.today ? iso(y - 1, +m[2], m[1]) : t; }
    if ((m = s.match(/^(\d\d?)[\/.\- ]([a-z]{3})[a-z]*[\/.\-, ]+(\d{2}|\d{4})$/i))) { const n = 'janfebmaraprmayjunjulaugsepoctnovdec'.indexOf(m[2].toLowerCase()); return n >= 0 && n % 3 === 0 ? iso(m[3], n / 3 + 1, m[1]) : ''; }
    return '';
  }
  // Always shown as DD-MM-YYYY, whatever the computer's own setting is
  function nice(s) { const d = day(s); return d ? d.split('-').reverse().join('-') : s.trim(); }

  body.addEventListener('paste', e => {
    const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\r/g, '').replace(/\n$/, '');
    if (!e.target.dataset.k || !/[\t\n]/.test(text)) return;
    e.preventDefault(); window.combo.close();
    const at = COLS.indexOf(e.target.dataset.k); let tr = e.target.closest('tr');
    text.split('\n').forEach((line, n) => {
      if (n) tr = tr.nextElementSibling || add();
      line.split('\t').forEach((v, c) => {
        const k = COLS[at + c]; if (!k) return;
        const i = cell(tr, k); v = v.trim();
        i.disabled = false;
        i.value = k === 'date' || k === 'bill_date' ? nice(v) : (k === 'cartons' || k === 'quantity' ? v.replace(/[, ]/g, '') : v);
        i.parentElement.classList.remove('bad'); i.parentElement.querySelectorAll('.why').forEach(x => x.remove());
        if (k === 'date' || k === 'bill_date') mark(i.parentElement, i.value && !day(i.value) ? D.say.baddate : '', true);
      });
      const it = items.get(norm(val(tr, 'item'))), c = num(val(tr, 'cartons'));
      if (it && it.pack && c && !val(tr, 'quantity')) cell(tr, 'quantity').value = Math.round(c * it.pack);
      show(tr);
    });
    if (used(body.lastElementChild)) add();
    dirty = true; tidy();
  });

  document.querySelector('[data-more]').addEventListener('click', () => { for (let n = 0; n < 10; n++) add(); tidy(); });
  form.addEventListener('submit', () => {
    form.elements.rows.value = JSON.stringify(Array.from(body.rows).filter(used).map(tr => { const r = {}; COLS.forEach(k => { r[k] = val(tr, k); }); r.date = day(r.date) || r.date; r.bill_date = day(r.bill_date) || r.bill_date; r.cartons = r.cartons.replace(/[, ]/g, ''); r.quantity = r.quantity.replace(/[, ]/g, ''); return r; }));
    dirty = false;
  });
  window.addEventListener('beforeunload', e => { if (dirty) { e.preventDefault(); e.returnValue = D.say.leave; } });

  D.rows.forEach((r, i) => add(r, D.wrong[i]));
  if (!D.rows.length) add({ date: D.today });
  while (body.rows.length < 10) add();
  dirty = D.rows.length > 0;
  tidy();
  const bad = body.querySelector('.bad input'); (bad || cell(body.rows[0], 'party')).focus();
})();

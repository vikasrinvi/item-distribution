// The conversation with the assistant. The server sends what it is doing, line by line, and then the answer.
(function () {
  'use strict';
  const root = document.querySelector('[data-chat]'), says = root.querySelector('[data-says]'), form = root.querySelector('[data-compose]'), box = form.elements.text, send = form.querySelector('[data-send]');
  let id = root.dataset.id || '', busy = false;
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; };
  const grow = () => { box.style.height = 'auto'; box.style.height = Math.min(box.scrollHeight + 4, 180) + 'px'; };
  const down = e => e.scrollIntoView({ block: 'start', behavior: matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth' });

  async function ask(text) {
    if (busy || !text.trim()) return;
    busy = true; send.disabled = true;
    const hello = root.querySelector('[data-hello]'); if (hello) hello.remove();
    const mine = el('article', 'say me'); mine.append(el('p', '', text)); says.append(mine);
    const wait = el('article', 'say bot wait'), words = el('div', 'words'), step = el('p', 'step', root.dataset.think), secs = el('span', 'secs'), loom = el('span', 'loom');
    words.append(loom, step, secs); wait.append(words); says.append(wait); box.value = ''; grow(); down(mine);
    const from = Date.now(), clock = setInterval(() => { const s = Math.round((Date.now() - from) / 1000); if (s >= 4) secs.textContent = root.dataset.seconds.replace(':n', s); }, 1000);
    let done = false;
    const line = l => {
      if (!l.trim()) return; const x = JSON.parse(l);
      if (x.chat && !id) {
        id = String(x.chat); history.replaceState(null, '', x.url);
        const li = el('li'), a = el('a', 'on', x.title); a.href = x.url; li.append(a); root.querySelector('[data-talks]').prepend(li);
      }
      if (x.step) step.textContent = x.step;
      if (x.done) { const t = document.createElement('template'); t.innerHTML = x.done.trim(); wait.replaceWith(t.content); done = true; if (window.dressCharts) window.dressCharts(says); }
    };
    try {
      const d = new FormData(); d.append('text', text); if (id) d.append('chat', id);
      const r = await fetch(root.dataset.chat, { method: 'POST', body: d, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf]').content, Accept: 'application/json' } });
      if (r.status === 419 || r.status === 401) { location.reload(); return; }
      if (!r.ok) throw 0;
      const reader = r.body.getReader(), dec = new TextDecoder(); let rest = '';
      for (;;) { const { value, done: end } = await reader.read(); rest += dec.decode(value || new Uint8Array(), { stream: !end }); const l = rest.split('\n'); rest = l.pop(); l.forEach(line); if (end) break; }
      line(rest); if (!done) throw 0;
    } catch (e) {
      const p = el('p', 'low', root.dataset.failed); words.replaceChildren(p); wait.classList.remove('wait'); box.value = text; grow();
    }
    clearInterval(clock); busy = false; send.disabled = false; box.focus({ preventScroll: true });
  }

  form.addEventListener('submit', e => { e.preventDefault(); ask(box.value); });
  box.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); ask(box.value); } });
  box.addEventListener('input', grow);
  root.addEventListener('click', e => { const b = e.target.closest('[data-try]'); if (b) ask(b.textContent); });
  if (box.value.trim()) ask(box.value); else box.focus({ preventScroll: true });
  const last = says.querySelector('.say.me:last-of-type') || says.lastElementChild; if (id && last) last.scrollIntoView({ block: 'center' });
})();

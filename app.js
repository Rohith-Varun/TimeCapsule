const $ = id => document.getElementById(id);
let capsules = [], offset = 0;

// Relative URL, so it works on any localhost port and folder
async function api(action, body) {
  const res = await fetch('api.php?action=' + action, {
    method: body ? 'POST' : 'GET',
    headers: { 'Content-Type': 'application/json', 'X-Requested-With': 'capsule' },
    body: body && JSON.stringify(body)
  });
  const data = await res.json().catch(() => ({ error: 'PHP is not running. Open this page through http://localhost, not as a file.' }));
  if (res.status === 401) show(false);
  if (!res.ok || data.error) throw new Error(data.error);
  return data;
}

function show(loggedIn) {
  $('auth').hidden = loggedIn;
  $('app').hidden = $('logout').hidden = !loggedIn;
}

async function load() {
  const data = await api('list');
  capsules = data.capsules;
  offset = data.now * 1000 - Date.now();
  show(true);
  render();
}

function timeLeft(ms) {
  const s = Math.max(0, Math.floor(ms / 1000));
  return `${Math.floor(s / 86400)}d ${Math.floor(s / 3600) % 24}h ${Math.floor(s / 60) % 60}m ${s % 60}s`;
}

function el(tag, text) {
  const node = document.createElement(tag);
  node.textContent = text;
  return node;
}

function render() {
  $('list').replaceChildren(...capsules.map(c => {
    const li = el('li', ''), open = c.message !== null;
    if (open) li.className = 'open';
    const info = el('p', open ? c.message : '');
    if (!open) info.dataset.at = c.unlock_at;
    const del = el('button', 'Delete');
    del.className = 'link';
    del.onclick = () => confirm('Delete this capsule?') && act(async () => { await api('delete', { id: c.id }); await load(); });
    li.append(el('h2', c.title), el('small', (open ? 'Opened ' : 'Opens ') + new Date(c.unlock_at * 1000).toLocaleString()), info, del);
    return li;
  }));
  if (!capsules.length) $('list').append(el('p', 'No capsules yet. Seal your first one above.'));
  tick();
}

function tick() {
  let ready = false;
  document.querySelectorAll('[data-at]').forEach(p => {
    const left = p.dataset.at * 1000 - (Date.now() + offset);
    p.textContent = 'Sealed. ' + timeLeft(left) + ' left';
    if (left <= 0) { ready = true; p.removeAttribute('data-at'); }
  });
  if (ready) act(load);
}

async function act(fn) {
  $('status').textContent = '';
  try { await fn(); } catch (e) { $('status').textContent = e.message; }
}

$('auth').onsubmit = e => {
  e.preventDefault();
  const form = e.target;
  act(async () => {
    await api(e.submitter.value || 'login', Object.fromEntries(new FormData(form)));
    form.reset();
    await load();
  });
};

$('create').onsubmit = e => {
  e.preventDefault();
  const form = e.target, f = Object.fromEntries(new FormData(form));
  act(async () => {
    await api('create', { title: f.title, message: f.message, unlock_at: Math.floor(new Date(f.unlock).getTime() / 1000) });
    form.reset();
    await load();
  });
};

$('logout').onclick = () => act(async () => { await api('logout', {}); capsules = []; show(false); });

setInterval(tick, 1000);
act(async () => {
  try { await load(); } catch (e) { if (e.message !== 'Please log in.') throw e; }
});

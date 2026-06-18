'use strict';

const EH = {
  currentTab: 'all',
  selected: null,
  debounceTimer: null,
  dashTimer: null,
  fullEvents: new Set()
};

const CATEGORY_COLORS = {
  tech: { bg: '#dbeafe', tx: '#1d4ed8', primary: '#2563eb' },
  design: { bg: '#ede9fe', tx: '#6d28d9', primary: '#7c3aed' },
  business: { bg: '#fef3c7', tx: '#b45309', primary: '#ea580c' },
  science: { bg: '#dcfce7', tx: '#15803d', primary: '#16a34a' }
};

async function loadEvents() {
  const keyword = document.getElementById('search-input')?.value.trim() || '';
  const category = document.getElementById('filter-cat')?.value || '';
  const hasPlaces = document.getElementById('filter-places')?.value === '1';
  showSkeletons();
  try {
    const response = await fetch('api/events.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ keyword, category, has_places: hasPlaces, tab: EH.currentTab })
    });
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const payload = await response.json();
    if (!payload.success) throw new Error(payload.error || 'Erreur API');
    renderCards(payload.data || []);
    updateHero();
  } catch (error) {
    console.error('[loadEvents]', error);
    document.getElementById('events-grid').innerHTML = `<div class="col-span-3 text-center py-16">
      <p class="font-display font-bold text-red-600">Impossible de charger les evenements.</p>
      <button onclick="loadEvents()" class="mt-4 px-5 py-2 rounded-lg text-white" style="background:#2563eb">Reessayer</button>
    </div>`;
    toast('Chargement impossible. Verifiez Apache/MySQL.', 'error');
  }
}

function filterTab(tab, el) {
  EH.currentTab = tab;
  document.querySelectorAll('.tab-btn').forEach(btn => btn.classList.remove('active'));
  if (el) el.classList.add('active');
  loadEvents();
}

function normalizeEvent(e) {
  const category = e.category || e.cat || 'tech';
  const registered = Number(e.registered_count ?? e.reg ?? 0);
  const capacity = Number(e.capacity ?? e.cap ?? 1);
  return {
    id: Number(e.id),
    title: e.title,
    cat: category,
    date: String(e.event_date || e.date || '').replace(' ', 'T'),
    loc: e.location || e.loc || '',
    cap: capacity,
    reg: registered,
    desc: e.description || e.desc || '',
    color: e.color_primary || CATEGORY_COLORS[category]?.primary || '#2563eb',
    fill: Number(e.fill_percentage ?? Math.round(registered / capacity * 100)),
    available: Number(e.available_places ?? (capacity - registered))
  };
}

function renderCards(events) {
  const grid = document.getElementById('events-grid');
  const list = (events || []).map(normalizeEvent);
  if (!list.length) {
    grid.innerHTML = `<div class="col-span-3 text-center py-16">
      <div class="text-5xl mb-4">🔍</div>
      <p class="font-display font-bold text-slate-600">Aucun evenement trouve</p>
      <p class="text-slate-400 text-sm mt-2">Modifiez vos filtres</p></div>`;
    return;
  }
  grid.innerHTML = list.map(e => {
    const pct = Math.max(0, Math.min(100, e.fill));
    const full = e.available <= 0;
    const warn = pct >= 80 && !full;
    const colors = CATEGORY_COLORS[e.cat] || { bg: '#f1f5f9', tx: '#334155', primary: e.color };
    const bar = full ? '#dc2626' : warn ? '#f59e0b' : e.color;
    const date = e.date ? new Date(e.date).toLocaleDateString('fr-FR', { weekday: 'short', day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' }) : '';
    return `<div class="event-card bg-white rounded-2xl border border-slate-200 overflow-hidden flex flex-col shadow-sm"
      data-id="${e.id}" data-title="${escapeHtml(e.title)}" data-cap="${e.cap}" data-reg="${e.reg}" data-date="${escapeHtml(e.date)}" data-loc="${escapeHtml(e.loc)}">
      <div class="h-2" style="background:${e.color}"></div>
      <div class="p-5 flex flex-col flex-1">
        <div class="flex items-start gap-2 mb-3 flex-wrap">
          <span class="badge" style="background:${colors.bg};color:${colors.tx}">${escapeHtml(e.cat)}</span>
          ${full ? '<span class="badge" style="background:#fee2e2;color:#dc2626">Complet</span>' : ''}
          ${warn ? '<span class="badge" style="background:#fef3c7;color:#b45309">Quasi plein</span>' : ''}
        </div>
        <h3 class="font-display font-bold text-base text-slate-900 mb-1 leading-snug">${escapeHtml(e.title)}</h3>
        <p class="text-xs text-slate-500 mb-1">${date}</p>
        <p class="text-xs text-slate-500 mb-3">${escapeHtml(e.loc)}</p>
        <p class="text-xs text-slate-600 leading-relaxed flex-1">${escapeHtml(e.desc)}</p>
        <div class="mt-4">
          <div class="flex justify-between text-xs font-display font-bold mb-1">
            <span class="text-slate-500">Capacite</span>
            <span style="color:${bar}" id="pl-${e.id}">${e.reg} / ${e.cap}</span>
          </div>
          <div class="cap-bar"><div class="cap-bar-fill" id="bar-${e.id}" style="width:${pct}%;background:${bar}"></div></div>
          <p class="text-xs text-slate-400 mt-1" id="remain-${e.id}">${full ? 'Aucune place disponible' : `${e.available} place(s) restante(s)`}</p>
        </div>
        <button ${full ? 'disabled' : `onclick="openReg(${e.id})"`} id="btn-${e.id}"
          class="mt-4 w-full py-2.5 rounded-xl font-display font-bold text-xs text-white tracking-wide transition ${full ? 'opacity-40 cursor-not-allowed' : 'hover:opacity-90'}"
          style="background:${full ? '#94a3b8' : e.color}">${full ? 'Complet' : "S'inscrire ->"}</button>
      </div>
    </div>`;
  }).join('');
}

function openReg(id) {
  const card = document.querySelector(`[data-id="${id}"]`);
  if (!card) return;
  EH.selected = {
    id,
    title: card.dataset.title,
    cap: Number(card.dataset.cap),
    reg: Number(card.dataset.reg),
    date: card.dataset.date,
    loc: card.dataset.loc
  };
  const pct = Math.round(EH.selected.reg / EH.selected.cap * 100);
  document.getElementById('m-title').textContent = EH.selected.title;
  document.getElementById('m-info').textContent = `${new Date(EH.selected.date).toLocaleDateString('fr-FR')} - ${EH.selected.loc}`;
  document.getElementById('m-places').textContent = `${EH.selected.cap - EH.selected.reg} place(s) restante(s)`;
  document.getElementById('m-bar').style.width = pct + '%';
  document.getElementById('modal-reg').classList.remove('hidden');
}

function closeReg() {
  document.getElementById('modal-reg').classList.add('hidden');
  EH.selected = null;
}

async function submitReg() {
  const name = document.getElementById('r-name').value.trim();
  const email = document.getElementById('r-email').value.trim();
  if (!name || !email || !EH.selected) {
    toast('Remplissez tous les champs.', 'error');
    return;
  }
  setLoad('btn-reg', 'lbl-reg', 'spn-reg', true, 'Inscription...');
  try {
    const response = await fetch('events/register.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ event_id: EH.selected.id, name, email })
    });
    const data = await response.json();
    if (!data.success) throw new Error(data.error || 'Inscription refusee');
    updateEventCard(EH.selected.id, data);
    closeReg();
    document.getElementById('r-name').value = '';
    document.getElementById('r-email').value = '';
    toast(data.confirmation_sent ? 'Inscription reussie. Ticket envoye.' : 'Inscription reussie. Email consigne dans les logs.', 'success');
    if (data.alert_sent) toast('Alerte 80% envoyee a l organisateur.', 'info');
    updateHero();
  } catch (error) {
    toast(error.message, 'error');
  } finally {
    setLoad('btn-reg', 'lbl-reg', 'spn-reg', false, "S'inscrire & recevoir le ticket PDF");
  }
}

function updateEventCard(eventId, data) {
  const card = document.querySelector(`[data-id="${eventId}"]`);
  if (card) {
    card.dataset.reg = data.registered_count;
  }
  const places = document.getElementById(`pl-${eventId}`);
  const bar = document.getElementById(`bar-${eventId}`);
  const remain = document.getElementById(`remain-${eventId}`);
  const btn = document.getElementById(`btn-${eventId}`);
  if (places) places.textContent = `${data.registered_count} / ${data.capacity}`;
  if (bar) {
    bar.style.width = data.capacity_pct + '%';
    bar.style.background = data.is_full ? '#dc2626' : data.capacity_pct >= 80 ? '#f59e0b' : '#2563eb';
  }
  if (remain) remain.textContent = data.is_full ? 'Aucune place disponible' : `${data.available_places} place(s) restante(s)`;
  if (data.is_full && btn) {
    btn.disabled = true;
    btn.textContent = 'Complet';
    btn.style.background = '#94a3b8';
    btn.classList.add('opacity-40', 'cursor-not-allowed');
    toast('Evenement complet en temps reel.', 'info');
  }
}

async function submitCreate() {
  const payload = {
    title: document.getElementById('f-title').value.trim(),
    description: document.getElementById('f-desc').value.trim(),
    date: document.getElementById('f-date').value,
    location: document.getElementById('f-lieu').value.trim(),
    capacity: Number(document.getElementById('f-cap').value || 0),
    category: document.getElementById('f-cat').value,
    organizer_email: document.getElementById('f-email').value.trim(),
    price: Number(document.getElementById('f-price')?.value || 0)
  };
  setLoad('btn-create', 'lbl-create', 'spn-create', true, 'Creation...');
  try {
    const response = await fetch('events/create.php', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify(payload)
    });
    const data = await response.json();
    if (!data.success) throw new Error(data.error || 'Creation impossible');
    toast('Evenement cree avec succes.', 'success');
    ['f-title', 'f-desc', 'f-lieu', 'f-email'].forEach(id => { const el = document.getElementById(id); if (el) el.value = ''; });
    loadEvents();
  } catch (error) {
    toast(error.message, 'error');
  } finally {
    setLoad('btn-create', 'lbl-create', 'spn-create', false, "Creer l'evenement");
  }
}

function startDash() {
  fetchStats();
  clearInterval(EH.dashTimer);
  EH.dashTimer = setInterval(fetchStats, 30000);
}

async function fetchStats() {
  try {
    const response = await fetch('api/stats.php');
    if (!response.ok) throw new Error('HTTP ' + response.status);
    const data = await response.json();
    if (!data.success) throw new Error(data.error || 'Erreur stats');
    anim('d-total', data.summary.total_registered);
    anim('d-new', data.summary.new_last_24h);
    document.getElementById('d-taux').textContent = data.summary.avg_fill_pct + '%';
    document.getElementById('d-alert').textContent = data.summary.alert_count;
    renderTop3(data.top3 || []);
    notifyNewFullEvents(data.per_event || []);
    document.getElementById('last-update').textContent = 'Mis a jour a ' + new Date().toLocaleTimeString('fr-FR');
  } catch (error) {
    console.error('[fetchStats]', error);
    toast('Dashboard indisponible. Nouvelle tentative dans 10s.', 'error');
    clearInterval(EH.dashTimer);
    setTimeout(startDash, 10000);
  }
}

function renderTop3(top) {
  document.getElementById('top-list').innerHTML = top.map((e, i) => {
    const color = e.fill_pct >= 100 ? '#dc2626' : e.fill_pct >= 80 ? '#f59e0b' : '#2563eb';
    return `<div class="flex items-center gap-4 p-3 rounded-xl bg-slate-50">
      <span class="font-display font-black text-2xl text-slate-200">0${i + 1}</span>
      <div class="flex-1">
        <p class="font-display font-bold text-sm text-slate-900 mb-1">${escapeHtml(e.title)}</p>
        <div class="cap-bar"><div class="cap-bar-fill" style="width:${e.fill_pct}%;background:${color}"></div></div>
      </div>
      <span class="badge font-display">${e.fill_pct}%</span>
    </div>`;
  }).join('');
}

function notifyNewFullEvents(events) {
  events.forEach(e => {
    if (e.is_full && !EH.fullEvents.has(e.id)) {
      EH.fullEvents.add(e.id);
      toast(`${e.title} est complet.`, 'info');
    }
  });
}

async function updateHero() {
  try {
    const response = await fetch('api/stats.php');
    const data = await response.json();
    if (!data.success) return;
    anim('h-total', data.summary.total_events);
    anim('h-inscrits', data.summary.total_registered);
    anim('h-complets', (data.per_event || []).filter(e => e.is_full).length);
    anim('h-new24', data.summary.new_last_24h);
  } catch (_) {}
}

function debounceSearch() {
  clearTimeout(EH.debounceTimer);
  EH.debounceTimer = setTimeout(loadEvents, 400);
}

function showSection(id, btn) {
  ['events', 'dashboard', 'create'].forEach(s => document.getElementById('sec-' + s).classList.toggle('hidden', s !== id));
  document.querySelectorAll('.nav-link').forEach(b => b.classList.remove('active'));
  if (btn) btn.classList.add('active');
  if (id === 'events') loadEvents();
  if (id === 'dashboard') startDash();
}

function showSkeletons() {
  const grid = document.getElementById('events-grid');
  if (!grid) return;
  grid.innerHTML = Array(3).fill(`<div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm">
    <div class="skeleton h-2 w-full mb-4 -mx-5 -mt-5" style="width:calc(100% + 40px);border-radius:0"></div>
    <div class="skeleton h-5 w-3/4 mb-2 mt-2"></div>
    <div class="skeleton h-3 w-1/2 mb-1"></div>
    <div class="skeleton h-3 w-2/3 mb-4"></div>
    <div class="skeleton h-2 w-full mb-4"></div>
  </div>`).join('');
}

function toast(msg, type = 'info') {
  const c = document.getElementById('toast-container');
  if (!c) return;
  const t = document.createElement('div');
  t.className = `toast ${type}`;
  t.textContent = msg;
  c.appendChild(t);
  setTimeout(() => {
    t.style.cssText = 'opacity:0;transform:translateX(120%);transition:all .3s';
    setTimeout(() => t.remove(), 300);
  }, 3500);
}

function setLoad(btn, lbl, spn, on, txt) {
  const button = document.getElementById(btn);
  const label = document.getElementById(lbl);
  const spinner = document.getElementById(spn);
  if (button) button.disabled = on;
  if (spinner) spinner.classList.toggle('hidden', !on);
  if (label && txt) label.textContent = txt;
}

function anim(id, target) {
  const el = document.getElementById(id);
  if (!el) return;
  const start = parseInt(el.textContent, 10) || 0;
  const diff = Number(target) - start;
  let i = 0;
  const timer = setInterval(() => {
    i++;
    el.textContent = Math.round(start + diff * (i / 20));
    if (i >= 20) {
      el.textContent = target;
      clearInterval(timer);
    }
  }, 20);
}

function escapeHtml(value) {
  return String(value ?? '').replace(/[&<>"']/g, ch => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;' }[ch]));
}

window.addEventListener('DOMContentLoaded', () => {
  if (location.hash === '#dashboard') {
    showSection('dashboard', document.querySelector('.nav-link:nth-child(2)'));
  } else {
    loadEvents();
    updateHero();
  }
});

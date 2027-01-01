(() => {
'use strict';
const $ = (s, r = document) => r.querySelector(s), app = $('#app');
const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const ico = n => `<svg class="ico" viewBox="0 0 24 24" aria-hidden="true">${ICONS[n]}</svg>`;
const S = { user: null, csrf: '', roles: {}, waiting: {} };
let turn = 0; // ignores answers that arrive after the person has moved to another page

const TOPICS = { 'farming-tips': 'Farming tips', 'market-insights': 'Market updates', 'crop-production-guides': 'Crop guides', 'agricultural-news': 'News', 'agribusiness-opportunities': 'Business opportunities', 'climate-smart-agriculture': 'Climate-smart farming' };
const KINDS = { 'agricultural-produce': 'Agricultural produce', 'seeds-seedlings': 'Seeds and seedlings', 'fertilizers-crop-inputs': 'Fertilizers and inputs', 'farming-tools-equipment': 'Tools and equipment' };
const STATUS = { new: ['New', 'wait'], in_progress: ['In progress', ''], completed: ['Completed', 'good'], cancelled: ['Cancelled', 'bad'], unread: ['Unread', 'wait'], read: ['Read', ''], archived: ['Archived', ''], published: ['On website', 'good'], draft: ['Draft', ''], pending: ['Waiting', 'wait'], approved: ['On website', 'good'], rejected: ['Hidden', 'bad'] };
const tag = s => `<span class="tag ${STATUS[s]?.[1] || ''}">${esc(STATUS[s]?.[0] || s)}</span>`;
const when = s => { if (!s) return 'Never'; const d = new Date(s.replace(' ', 'T')); return isNaN(d) ? esc(s) : d.toLocaleDateString('en-GB', { day: 'numeric', month: 'short', year: 'numeric' }) + ', ' + d.toLocaleTimeString('en-GB', { hour: '2-digit', minute: '2-digit' }); };
const src = p => !p ? '' : /^(https?:|data:)/i.test(p) ? p : '../' + p;
const thumb = (p, i) => p ? `<img src="${esc(src(p))}" alt="" loading="lazy">` : `<span class="ph">${ico(i)}</span>`;
const main = (x, title, sub, pic) => `<div class="main">${pic || ''}<div><button class="open" data-open="${x.id}">${esc(title)}</button><span class="sub">${esc(sub)}</span></div></div>`;

const replied = x => +x.replies ? ' <span class="tag good">Replied</span>' : '';

// Each list page: its words, columns and statuses.
const LISTS = {
  enquiries: { name: 'Enquiries', about: 'Product requests sent from the Marketplace.', st: ['new', 'in_progress', 'completed', 'cancelled'], none: 'No enquiries yet', hint: 'When a visitor asks about a product, it appears here.',
    cols: ['Customer', 'Product', 'Received', 'Status'], row: x => [main(x, x.name, x.reference_no), esc(x.product_name || KINDS[x.category] || x.category || 'Not given'), `<span class="nowrap muted">${when(x.created_at)}</span>`, tag(x.status) + replied(x)] },
  messages: { name: 'Messages', about: 'Messages sent from the contact form.', st: ['unread', 'read', 'archived'], none: 'No messages yet', hint: 'Messages from your contact form appear here.',
    cols: ['From', 'Received', 'Status'], row: x => [main(x, x.name, (x.subject ? x.subject + ': ' : '') + x.message), `<span class="nowrap muted">${when(x.created_at)}</span>`, tag(x.status) + replied(x)] },
  products: { name: 'Products', one: 'product', about: 'What visitors see in the Marketplace.', st: ['published', 'draft', 'archived'], none: 'No products yet', hint: 'Add your first product so buyers have something to ask about.',
    cols: ['Product', 'Category', 'Status'], row: x => [main(x, x.title, x.description, thumb(x.image, 'products')), esc(KINDS[x.category] || x.category), tag(x.status)] },
  articles: { name: 'Articles', one: 'article', about: 'Guides and news in the Knowledge Hub.', st: ['published', 'draft', 'archived'], none: 'No articles yet', hint: 'Write your first farming tip or market update.',
    cols: ['Article', 'Topic', 'Status'], row: x => [main(x, x.title, x.excerpt, thumb(x.image, 'articles')), esc(TOPICS[x.category] || x.category), tag(x.status)] },
  comments: { name: 'Comments', about: 'Readers’ comments stay hidden until you approve them.', st: ['pending', 'approved', 'rejected'], none: 'No comments yet', hint: 'Comments on your articles wait here for approval.',
    cols: ['Comment', 'Article', 'Status'], row: x => [main(x, x.name, x.comment), esc(x.article_title), tag(x.status)] },
  testimonials: { name: 'Testimonials', one: 'testimonial', about: 'What farmers and buyers say about you. Only publish words they agreed to share.', st: ['published', 'pending', 'rejected'], none: 'No testimonials yet', hint: 'Add a real quote from a farmer or buyer, with their permission.',
    cols: ['Person', 'Status'], row: x => [main(x, x.name, x.quote, thumb(x.image, 'testimonials')), tag(x.status)] },
  partners: { name: 'Partners', one: 'partner', about: 'Logos that scroll across the homepage.', st: ['published', 'draft'], none: 'No partner logos yet', hint: 'The homepage shows “Your logo here” until you add the first one.',
    cols: ['Partner', 'Order', 'Status'], row: x => [main(x, x.name, x.website || 'No website link', thumb(x.image, 'partners').replace('<img', '<img class="fit"')), esc(x.sort_order), tag(x.status)] },
};
const PAGES = ['overview', 'enquiries', 'messages', 'products', 'articles', 'comments', 'testimonials', 'partners', 'website', 'team', 'settings', 'activity'];
const NAMES = { overview: 'Overview', website: 'Website text', team: 'Team and roles', settings: 'Settings', activity: 'Activity log' };
const can = a => S.user?.can[a] || '', write = a => can(a) === 'w', nameOf = p => NAMES[p] || LISTS[p].name;

async function api(a, data, params = {}) {
  const opt = data === undefined ? {} : { method: 'POST', headers: { 'X-CSRF': S.csrf }, body: data instanceof FormData ? data : JSON.stringify(data) };
  if (opt.body && !(data instanceof FormData)) opt.headers['Content-Type'] = 'application/json';
  let res, out;
  try { res = await fetch('api.php?' + new URLSearchParams({ a, ...params }), opt); } catch { throw Error('No connection. Check your internet and try again.'); }
  try { out = await res.json(); } catch { throw Error('The server gave an answer that could not be read. Please try again.'); }
  if (!out.ok) { if (res.status === 401 && S.user) { S.user = null; document.querySelectorAll('dialog').forEach(d => d.remove()); gate(false, out.error); } throw Error(out.error); }
  return out;
}
let toastTimer;
function toast(msg, bad) { const d = document.createElement('div'); d.textContent = msg; if (bad) d.className = 'bad'; const box = $('dialog[open]') || document.body; box.append($('#toast')); $('#toast').replaceChildren(d); clearTimeout(toastTimer); toastTimer = setTimeout(() => $('#toast').replaceChildren(), 4500); }
const keepToast = () => document.body.append($('#toast'));

// Runs a form: stops double clicks and shows the server's message inside the form.
function onSubmit(form, fn) {
  form.addEventListener('submit', async e => {
    e.preventDefault(); const b = $('[type=submit]', form), err = $('.err', form); if (b.disabled) return; b.disabled = true; err.hidden = true;
    try { await fn(Object.fromEntries(new FormData(form))); } catch (x) { if (form.isConnected) { err.textContent = x.message; err.hidden = false; err.scrollIntoView({ block: 'nearest' }); } } finally { b.disabled = false; }
  });
}
const field = (name, label, value = '', o = {}) => `<div class="field"><label for="f-${name}">${esc(label)}</label>${o.area ? `<textarea id="f-${name}" name="${name}" rows="${o.area}" maxlength="${o.max || 5000}" ${o.need ? 'required' : ''}>${esc(value)}</textarea>` : `<input id="f-${name}" name="${name}" type="${o.type || 'text'}" value="${esc(value)}" maxlength="${o.max || 190}" ${o.min ? `minlength="${o.min}"` : ''} autocomplete="${o.auto || 'off'}" ${o.need ? 'required' : ''}>`}${o.hint ? `<span class="hint">${esc(o.hint)}</span>` : ''}</div>`;
const pick = (name, label, options, value) => `<div class="field"><label for="f-${name}">${esc(label)}</label><select id="f-${name}" name="${name}">${Object.entries(options).map(([v, t]) => `<option value="${v}" ${v === value ? 'selected' : ''}>${esc(t)}</option>`).join('')}</select></div>`;
const statusPick = (r, v) => pick('status', 'Status', Object.fromEntries(LISTS[r].st.map(s => [s, STATUS[s][0]])), v);

/* Sign in */
function gate(setup, message, email = '') {
  keepToast(); document.title = 'Sign in | IsokoAgriconnect'; document.body.className = '';
  app.innerHTML = `<div class="gate"><div class="photo"><p>Connecting farmers to markets, buyers &amp; suppliers.</p></div><div class="box"><form><div class="brand"><img src="../assets/isoko-icon.jpg" alt="">IsokoAgriconnect Ltd</div>
  <h1>${setup ? 'Create the first administrator' : 'Sign in'}</h1><p class="muted">${setup ? 'This happens once. You can add the rest of your team afterwards.' : 'Use the email and password your administrator gave you.'}</p><p class="err" role="alert" ${message ? '' : 'hidden'}>${esc(message || '')}</p>
  ${setup ? field('name', 'Your name', '', { need: 1, max: 120, auto: 'name' }) : ''}${field('email', 'Email', email, { type: 'email', need: 1, auto: 'username' })}${field('password', setup ? 'Choose a password' : 'Password', '', { type: 'password', need: 1, max: 72, min: setup ? 12 : 0, auto: setup ? 'new-password' : 'current-password', hint: setup ? 'At least 12 characters.' : '' })}
  ${setup ? field('db_pass', 'Database password', '', { type: 'password', need: 1, hint: 'The one in your private settings file. It proves that you own this website.' }) : ''}<button class="btn" type="submit">${setup ? 'Create account' : 'Sign in'}</button>${setup ? '' : '<p class="alt"><button type="button" class="link" id="forgot">Forgot your password?</button></p>'}</form></div></div>`;
  if (!setup) $('#forgot').onclick = () => forgot($('#f-email').value);
  onSubmit($('form', app), async d => { enter(await api(setup ? 'setup' : 'login', d)); });
}
// Swaps the sign-in form for another one on the same page.
function gateForm(title, text, body, button, fn) {
  if (!$('.gate')) gate(false); document.title = title + ' | IsokoAgriconnect'; const old = $('.gate form'), form = document.createElement('form');
  form.innerHTML = `<div class="brand"><img src="../assets/isoko-icon.jpg" alt="">IsokoAgriconnect Ltd</div><h1 tabindex="-1">${esc(title)}</h1><p class="muted">${esc(text)}</p><p class="err" role="alert" hidden></p>${body}${button ? `<button class="btn" type="submit">${button}</button>` : ''}<p class="alt"><button type="button" class="link" data-back>Back to sign in</button></p>`;
  old.replaceWith(form); $('[data-back]', form).onclick = () => gate(false); if (fn) onSubmit(form, fn); ($('input', form) || $('h1', form)).focus(); return form;
}
function forgot(email = '') {
  gateForm('Forgot your password?', 'Enter the email you sign in with. We will send you a link to choose a new password.', field('email', 'Email', email, { type: 'email', need: 1, auto: 'username' }), 'Send the link', async d => {
    await api('forgot', d); gateForm('Check your email', `If ${d.email} has an account here, a link is on its way. It works once and lasts one hour. Look in your spam folder too. If nothing arrives, ask your administrator to set a new password for you.`, '');
  });
}
async function reset(token) {
  history.replaceState(null, '', location.pathname); // keeps the private link out of the browser history
  let who; try { who = (await api('reset_check', { token })).email; } catch (e) { forgot(); const x = $('.gate .err'); x.textContent = e.message; x.hidden = false; return; }
  gateForm('Choose a new password', 'For ' + who + '. Other devices will be signed out.', field('password', 'New password', '', { type: 'password', need: 1, min: 12, max: 72, auto: 'new-password', hint: 'At least 12 characters.' }) + field('again', 'New password again', '', { type: 'password', need: 1, max: 72, auto: 'new-password' }), 'Save and sign in', async v => {
    if (v.password !== v.again) throw Error('The two new passwords are not the same.'); const r = await api('reset', { token, password: v.password }); enter(r); toast('Your new password is saved.');
  });
}
function start() {
  const token = /^#reset\/(\w+)$/.exec(location.hash)?.[1];
  return api('me').then(r => { if (!token) return enter(r); S.csrf = r.csrf; S.user = null; return reset(token); });
}
function enter(r) { S.csrf = r.csrf; S.user = r.user; S.roles = r.roles || {}; if (!S.user) return gate(r.setup); shell(); route(); }

/* Frame and menu */
function shell() {
  const u = S.user, item = p => `<a href="#${p}" data-page="${p}">${ico(p)}${nameOf(p)}<span class="n" hidden></span></a>`, open = PAGES.filter(can), admin = open.filter(p => ['team', 'settings', 'activity'].includes(p));
  app.innerHTML = `<div class="shell"><button class="shade" aria-label="Close menu"></button><header class="topbar"><button class="icon-btn" id="menu" aria-label="Open menu" aria-expanded="false">${ico('menu')}</button><div class="brand"><img src="../assets/isoko-icon.jpg" alt="">IsokoAgriconnect</div></header>
  <aside class="side"><div class="brand"><img src="../assets/isoko-icon.jpg" alt="">IsokoAgriconnect Ltd</div><nav aria-label="Dashboard">${open.filter(p => !admin.includes(p)).map(item).join('')}${admin.length ? '<hr>' + admin.map(item).join('') : ''}</nav>
  <div class="who"><a href="../index.html" target="_blank" rel="noopener">${ico('site')}View website</a><button class="me" id="me"><span class="avatar">${esc([...u.name][0]?.toUpperCase())}</span><span><b>${esc(u.name)}</b><span>${esc(u.role_label)}</span></span></button><button id="out">${ico('out')}Sign out</button></div></aside><main id="main" tabindex="-1"></main></div>`;
  const nav = on => { document.body.classList.toggle('nav-open', on); $('#menu').setAttribute('aria-expanded', on); if (on) $('.side nav a').focus(); };
  $('#menu').onclick = () => nav(true); $('.shade').onclick = () => nav(false); $('.side nav').onclick = e => { if (e.target.closest('a')) nav(false); };
  $('.side').onkeydown = e => { if (e.key === 'Escape') { nav(false); $('#menu').focus(); } };
  $('#me').onclick = () => { nav(false); account(); };
  $('#out').onclick = async () => { try { await api('logout', {}); } catch {} location.reload(); };
  refreshCounts();
}
function showCounts(w) { S.waiting = w; document.querySelectorAll('[data-page] .n').forEach(n => { const c = w[n.parentNode.dataset.page] || 0; n.textContent = c; n.hidden = !c; n.setAttribute('aria-label', c + ' waiting'); }); }
async function refreshCounts() { try { showCounts((await api('overview', undefined, { days: 7 })).waiting); } catch {} }
function route() {
  if (!S.user) return; const [p, id] = location.hash.slice(1).split('/'), page = PAGES.includes(p) && can(p) ? p : 'overview'; turn++;
  document.querySelectorAll('[data-page]').forEach(a => a.dataset.page === page ? a.setAttribute('aria-current', 'page') : a.removeAttribute('aria-current'));
  document.title = nameOf(page) + ' | IsokoAgriconnect dashboard'; window.scrollTo(0, 0);
  ({ overview, website, team, settings, activity }[page] || (() => list(page, id)))();
}
window.addEventListener('hashchange', () => location.hash.startsWith('#reset/') ? start() : route());
const head = (t, p, acts = '') => `<div class="head"><div><h1>${esc(t)}</h1><p>${esc(p)}</p></div><div class="acts">${acts}</div></div>`;
const trouble = (el, e, again) => { if (!S.user) return; el.innerHTML = `<div class="empty"><h2>This did not load</h2><p>${esc(e.message)}</p><button class="btn soft">Try again</button></div>`; $('button', el).onclick = again; };

/* Overview */
let days = 30;
async function overview() {
  const t = turn, m = $('#main'); if (!$('#ov', m)) m.innerHTML = head('Hello, ' + S.user.name.split(' ')[0], S.user.role === 'viewer' ? 'Here is how the website is doing.' : 'Here is what needs your attention.') + '<div id="ov"><p class="muted">Loading…</p></div>';
  const box = $('#ov'); box.classList.add('busy'); let d;
  try { d = await api('overview', undefined, { days }); } catch (e) { box.classList.remove('busy'); return t === turn && trouble(box, e, overview); }
  if (t !== turn) return; box.classList.remove('busy'); showCounts(d.waiting);
  const words = { enquiries: ['new enquiry', 'new enquiries'], messages: ['unread message', 'unread messages'], comments: ['comment to approve', 'comments to approve'], testimonials: ['testimonial to approve', 'testimonials to approve'] };
  const live = { products: ['product on the website', 'products on the website'], articles: ['article on the website', 'articles on the website'] };
  const tile = (k, n, w, due) => `<a href="#${k}" class="${due && n ? 'due' : ''}">${ico(k)}<span><b>${n}</b>${w[n === 1 ? 0 : 1]}</span></a>`;
  const tiles = Object.entries(d.waiting).map(([k, n]) => tile(k, n, words[k], 1)).concat(Object.entries(d.live || {}).filter(() => Object.keys(d.waiting).length < 4).map(([k, n]) => tile(k, n, live[k])));
  const top = Math.max(...d.visits.map(v => v.visitors)), step = [1, 2, 5, 10, 20, 25, 50, 100, 200, 250, 500, 1000, 2500, 5000, 10000, 50000, 100000].find(s => s * 4 >= top) || Math.ceil(top / 4), ticks = Math.max(1, Math.ceil(top / step)), max = step * ticks;
  const day = (s, o = { day: 'numeric', month: 'short' }) => new Date(s + 'T12:00').toLocaleDateString('en-GB', o);
  box.innerHTML = `<div class="waiting">${tiles.join('')}</div><div class="two"><section class="panel"><div class="panel-head"><h2>Website visitors</h2><div class="seg" role="group" aria-label="Time period">${[7, 30, 90].map(n => `<button data-days="${n}" aria-pressed="${n === days}">${n} days</button>`).join('')}</div></div>
  <div class="chart"><span class="big">${d.visitors.toLocaleString()}</span> <span class="muted">${d.visitors === 1 ? 'visitor' : 'visitors'} in the last ${days} days</span>${top ? `<div class="plot">${Array.from({ length: ticks + 1 }, (_, i) => `<div class="grid" style="bottom:${i / ticks * 100}%"><span>${(i * step).toLocaleString()}</span></div>`).join('')}${d.visits.map((v, i) => `<button data-i="${i}" aria-label="${day(v.day)}: ${v.visitors} visitors" tabindex="${i === d.visits.length - 1 ? 0 : -1}"><i style="height:${v.visitors / max * 100}%"></i></button>`).join('')}<div class="tip" hidden></div></div><div class="axis"><span>${day(d.visits[0].day)}</span><span>${day(d.visits[d.visits.length >> 1].day)}</span><span>Today</span></div>
  <details class="data"><summary>See the numbers</summary><div><table><thead><tr><th>Day</th><th>Visitors</th></tr></thead><tbody>${[...d.visits].reverse().map(v => `<tr><td>${day(v.day)}</td><td>${v.visitors}</td></tr>`).join('')}</tbody></table></div></details>` : '<p class="muted" style="padding:34px 0">No visits recorded in this period yet.</p>'}</div></section>
  <section class="panel"><div class="panel-head"><h2>Most viewed pages</h2></div>${d.pages.length ? `<ul class="rows">${d.pages.map(p => `<li><span>${esc(pageName(p.path))}</span><b>${Number(p.views).toLocaleString()}</b></li>`).join('')}</ul>` : '<p class="muted pad">Nothing to show yet.</p>'}</section></div>
  ${d.latest ? `<section class="panel"><div class="panel-head"><h2>Latest enquiries</h2><a href="#enquiries">See all</a></div>${d.latest.length ? `<ul class="rows">${d.latest.map(x => `<li><span><b>${esc(x.name)}</b><br><span class="muted small">${esc(x.product_name || KINDS[x.category] || 'General')} · ${when(x.created_at)}</span></span>${tag(x.status)}</li>`).join('')}</ul>` : '<p class="muted pad">No enquiries yet.</p>'}</section>` : ''}`;
  box.querySelectorAll('[data-days]').forEach(b => b.onclick = () => { days = +b.dataset.days; overview(); });
  const plot = $('.plot', box); if (!plot) return; const tip = $('.tip', plot), bars = [...plot.querySelectorAll('button')];
  const show = b => { const v = d.visits[b.dataset.i], n = document.createElement('b'); n.textContent = v.visitors + (v.visitors === 1 ? ' visitor' : ' visitors'); tip.replaceChildren(n, day(v.day, { weekday: 'short', day: 'numeric', month: 'short' })); tip.hidden = false; const half = tip.offsetWidth / 2; tip.style.left = Math.min(plot.clientWidth - half, Math.max(half, b.offsetLeft + b.offsetWidth / 2)) + 'px'; tip.style.top = (190 - 190 * v.visitors / max - 8) + 'px'; };
  bars.forEach((b, i) => { b.onpointerenter = b.onfocus = b.onclick = () => show(b); b.onblur = () => tip.hidden = true; b.onkeydown = e => { const n = { ArrowLeft: bars[i - 1], ArrowRight: bars[i + 1] }[e.key]; if (n) { b.tabIndex = -1; n.tabIndex = 0; n.focus(); } }; });
  plot.onpointerleave = () => tip.hidden = true;
}
const pageName = p => { const f = p.split('/').pop().split('?')[0].replace('.html', ''); return !f || f === 'index' ? 'Homepage' : TOPICS[f] || KINDS[f] || f.replace(/-/g, ' ').replace(/^./, c => c.toUpperCase()); };

/* Lists */
function list(r) {
  const L = LISTS[r], t = turn, m = $('#main'), st = { status: '', q: '', page: 1 }; let items = [];
  const acts = (r === 'enquiries' ? `<button class="btn soft" id="csv">${ico('down')}Download for Excel</button>` : '') + (L.one && write(r) ? `<button class="btn" id="add">${ico('plus')}Add ${L.one}</button>` : '');
  m.innerHTML = head(L.name, L.about, acts) + `${write(r) ? '' : '<p class="note">You can look at this page but not change it.</p>'}<section class="panel"><div class="tools"><div class="find">${ico('search')}<input type="search" aria-label="Search ${L.name.toLowerCase()}" placeholder="Search"></div><div class="tabs" role="group" aria-label="Filter by status"></div></div><div id="rows"><p class="muted pad">Loading…</p></div></section>`;
  const rows = $('#rows'); let ask = 0;
  async function load() {
    const me = ++ask; rows.classList.add('busy'); let d;
    try { d = await api('list', undefined, { r, ...st }); } catch (e) { rows.classList.remove('busy'); return t === turn && trouble(rows, e, load); }
    if (t !== turn || me !== ask) return; rows.classList.remove('busy'); items = d.items;
    if (st.page > d.pages) { st.page = d.pages; return load(); }
    const all = Object.values(d.counts).reduce((a, b) => a + b, 0);
    $('.tabs', m).innerHTML = [['', 'All', all], ...L.st.map(s => [s, STATUS[s][0], d.counts[s] || 0])].map(([s, n, c]) => `<button data-s="${s}" aria-pressed="${s === st.status}">${n} <span>${c}</span></button>`).join('');
    if (!items.length) { const first = !all; rows.innerHTML = `<div class="empty">${ico(first ? r : 'search')}<h2>${first ? L.none : 'Nothing matches'}</h2><p>${first ? L.hint : 'Try a different word or status.'}</p>${first && L.one && write(r) ? `<button class="btn">Add ${L.one}</button>` : ''}</div>`; const b = $('.btn', rows); if (b) b.onclick = () => edit({}); return; }
    rows.innerHTML = `<table class="list"><thead><tr>${L.cols.map(c => `<th scope="col">${c}</th>`).join('')}</tr></thead><tbody>${items.map(x => `<tr>${L.row(x).map(c => `<td>${c}</td>`).join('')}</tr>`).join('')}</tbody></table>${d.pages > 1 ? `<div class="pager"><button class="icon-btn" data-go="-1" aria-label="Previous page" ${st.page < 2 ? 'disabled' : ''}>${ico('left')}</button>Page ${st.page} of ${d.pages}<button class="icon-btn" data-go="1" aria-label="Next page" ${st.page >= d.pages ? 'disabled' : ''}>${ico('right')}</button></div>` : ''}`;
  }
  const done = msg => { toast(msg); load(); refreshCounts(); }, edit = x => EDIT[r](x, done);
  let wait; $('.find input', m).oninput = e => { clearTimeout(wait); wait = setTimeout(() => { st.q = e.target.value; st.page = 1; load(); }, 250); };
  $('.tabs', m).onclick = e => { const b = e.target.closest('button'); if (b) { st.status = b.dataset.s; st.page = 1; load(); } };
  rows.onclick = e => { const go = e.target.closest('[data-go]'), o = e.target.closest('[data-open]'); if (go) { st.page += +go.dataset.go; load(); } if (o) edit(items.find(x => x.id == o.dataset.open)); };
  if ($('#add')) $('#add').onclick = () => edit({}); if ($('#csv')) $('#csv').onclick = () => { location.href = 'api.php?' + new URLSearchParams({ a: 'export', status: st.status, q: st.q }); };
  load();
}

/* Side panel used for viewing and editing */
function drawer(title, body, o = {}) {
  const d = document.createElement('dialog'); d.className = 'drawer' + (o.wide ? ' wide' : ''); d.setAttribute('aria-labelledby', 'd-title');
  d.innerHTML = `<form><div class="d-head"><h2 id="d-title">${esc(title)}</h2><button type="button" class="icon-btn" data-x aria-label="Close">${ico('close')}</button></div><div class="d-body"><p class="err" role="alert" hidden></p>${body}</div>${o.save || o.remove || o.more ? `<div class="d-foot">${o.save ? `<button class="btn" type="submit">${o.save}</button>` : ''}${o.more || ''}${o.remove ? `<button type="button" class="btn danger" data-del>${ico('trash')}Delete</button>` : ''}</div>` : ''}</form>`;
  const form = $('form', d); let dirty = false; form.addEventListener('input', () => dirty = true); d.touch = () => dirty = true;
  const close = () => { keepToast(); d.close(); d.remove(); }, leave = async () => { if ((!dirty && !d.unsent?.()) || await confirmBox('Close without saving?', 'Your changes will be lost.', 'Close without saving', 'Keep editing')) close(); };
  d.addEventListener('cancel', e => { if (e.target !== d) return; e.preventDefault(); leave(); }); $('[data-x]', d).onclick = leave; d.onmousedown = e => { if (e.target === d) leave(); };
  if (o.onSave) onSubmit(form, async v => { await o.onSave(v, d); close(); o.done(o.said || 'Saved.'); }); else form.onsubmit = e => e.preventDefault();
  if (o.remove) $('[data-del]', d).onclick = async () => { if (!await confirmBox('Delete this for good?', o.remove, 'Delete', 'Keep it', true)) return; try { await o.onRemove(); close(); o.done('Deleted.'); } catch (e) { toast(e.message, true); } };
  document.body.append(d); d.showModal(); d.shut = close; return d;
}
function confirmBox(title, text, yes, no, red) {
  return new Promise(ok => { const d = document.createElement('dialog'); d.className = 'ask'; d.innerHTML = `<h2>${esc(title)}</h2><p>${esc(text)}</p><div class="acts"><button class="btn soft" value="n">${esc(no)}</button><button class="btn ${red ? 'red' : ''}" value="y">${esc(yes)}</button></div>`; const end = v => { d.close(); d.remove(); ok(v); }; d.oncancel = e => { e.preventDefault(); e.stopPropagation(); end(false); }; d.onclick = e => { const b = e.target.closest('button'); if (b) end(b.value === 'y'); }; document.body.append(d); d.showModal(); });
}
const facts = o => `<dl class="facts">${Object.entries(o).filter(([, v]) => v).map(([k, v]) => `<dt>${k}</dt><dd>${esc(v)}</dd>`).join('')}</dl>`;
const reach = x => { const p = (x.phone || '').replace(/[^\d+]/g, '').replace(/^\+|^00/, '').replace(/^0(?=7\d{8}$)/, '250'); return `<div class="contact"><a class="btn soft" href="mailto:${esc(encodeURIComponent(x.email).replace('%40', '@'))}">${ico('messages')}Email</a>${p ? `<a class="btn soft" href="tel:+${p}">${ico('phone')}Call</a><a class="btn soft" href="https://wa.me/${p}" target="_blank" rel="noopener">${ico('comments')}WhatsApp</a>` : ''}</div>`; };

/* Photos are made smaller in the browser first, so large phone photos work on slow connections. */
async function shrink(file) {
  if (!/^image\/(jpeg|png|webp)$/.test(file.type)) throw Error('Please choose a JPG, PNG or WebP photo.');
  let bmp; try { bmp = await createImageBitmap(file); } catch { throw Error('That photo could not be opened. Try another one.'); }
  const k = Math.min(1, 1600 / Math.max(bmp.width, bmp.height)), c = document.createElement('canvas'); c.width = Math.round(bmp.width * k); c.height = Math.round(bmp.height * k); const pen = c.getContext('2d'); pen.drawImage(bmp, 0, 0, c.width, c.height);
  const make = type => new Promise(r => c.toBlob(r, type, .84)); let b = await make('image/webp'); if (b.type !== 'image/webp') { pen.globalCompositeOperation = 'destination-over'; pen.fillStyle = '#fff'; pen.fillRect(0, 0, c.width, c.height); b = await make('image/jpeg'); } // older iPhones cannot write WebP, and JPG needs a background
  return new File([b], file.name.replace(/\.\w+$/, '') + (b.type === 'image/webp' ? '.webp' : '.jpg'), { type: b.type });
}
async function sendPhoto(file) { const f = new FormData(); f.append('photo', await shrink(file)); return (await api('upload', f)).path; }
function choosePhoto(then) { const i = document.createElement('input'); i.type = 'file'; i.accept = 'image/jpeg,image/png,image/webp'; i.onchange = async () => { if (!i.files[0]) return; try { await then(i.files[0]); } catch (e) { toast(e.message, true); } }; i.click(); }
const photoField = (v, label = 'Photo') => `<div class="field"><span class="lab">${label}</span><div class="pic"><div data-pic></div><div><button type="button" class="btn soft" data-up>${ico('photo')}Choose photo</button><button type="button" class="btn soft" data-clear>Remove</button></div></div><input type="hidden" name="image" value="${esc(v || '')}"></div>`;
function wirePhoto(d) {
  const i = $('[name=image]', d), show = () => { $('[data-pic]', d).innerHTML = thumb(i.value, 'photo'); $('[data-clear]', d).hidden = !i.value; }, up = $('[data-up]', d);
  up.onclick = () => choosePhoto(async f => { const save = $('[type=submit]', d); up.disabled = save.disabled = true; try { i.value = await sendPhoto(f); d.touch(); show(); } finally { up.disabled = save.disabled = false; } });
  $('[data-clear]', d).onclick = () => { i.value = ''; d.touch(); show(); }; show();
}
// Photos inside an article: press one to move it up or down or delete it, or drag it. The controls sit outside the text, so they are never saved with it.
function photoTools(ed, d) {
  const box = document.createElement('div'), line = document.createElement('div'); let img = null, drag = null, spot = null;
  box.className = 'photo-tools'; line.className = 'photo-line'; box.hidden = line.hidden = true;
  box.innerHTML = `<div role="toolbar" aria-label="Photo">${[['up', 'moveup', 'Move up'], ['down', 'movedown', 'Move down'], ['del', 'trash', 'Delete']].map(([k, i, l]) => `<button type="button" data-k="${k}" aria-label="${l}${k === 'del' ? ' photo' : ''}">${ico(i)}<span>${l}</span></button>`).join('')}</div>`;
  ed.after(box, line); ed.parentNode.classList.add('has-photos');
  const blank = n => !n.textContent.trim() && !(n.nodeType === 1 && (n.matches('img') || n.querySelector('img')));
  const block = n => { while (n && n.parentNode !== ed) n = n.parentNode; return n; }; // the paragraph, list or heading a photo is in
  const alone = b => b.nodeType === 1 && b.querySelectorAll('img').length === 1 && (b.matches('figure') || !b.textContent.trim());
  const next = (b, way) => { let n = b; do n = n[way]; while (n && blank(n)); return n; }; // empty lines do not count as a step
  // Puts the photo before `ref` (null = at the end). A photo that shares its paragraph with words is taken out of it first.
  const put = (pic, ref) => { let b = block(pic); if (!alone(b)) { b = document.createElement('p'); b.append(pic); } if (b !== ref) ed.insertBefore(b, ref); d.touch(); pick(pic); pic.scrollIntoView({ block: 'nearest' }); };
  const place = () => { if (!img || !ed.contains(img)) { img = null; box.hidden = true; return; } const a = img.getBoundingClientRect(), p = ed.parentNode.getBoundingClientRect(); Object.assign(box.style, { left: a.left - p.left + 'px', top: a.top - p.top + 'px', width: a.width + 'px', height: a.height + 'px' }); };
  const pick = pic => {
    img = pic; box.hidden = !pic; if (!pic) return; place();
    const b = block(pic), own = alone(b), had = box.contains(document.activeElement);
    $('[data-k=up]', box).disabled = own && !next(b, 'previousSibling'); $('[data-k=down]', box).disabled = own && !next(b, 'nextSibling');
    if (had && !box.contains(document.activeElement)) $('button:enabled', box).focus();
  };
  const remove = async () => {
    const pic = img; if (!pic || !await confirmBox('Delete this photo?', 'It will be taken out of the article when you save.', 'Delete', 'Keep it', true)) return;
    const b = block(pic); alone(b) ? b.remove() : pic.remove(); if (!ed.firstChild) ed.innerHTML = '<p><br></p>'; d.touch(); pick(null); ed.focus({ preventScroll: true });
  };
  box.onmousedown = e => e.preventDefault();
  box.onclick = e => {
    const k = e.target.closest('button')?.dataset.k; if (!k || !img) return; if (k === 'del') return remove();
    const b = block(img), own = alone(b);
    if (k === 'up') put(img, own ? next(b, 'previousSibling') : b); else put(img, (own ? next(b, 'nextSibling') : b).nextSibling);
  };
  ed.addEventListener('click', e => pick(e.target.matches('img') ? e.target : null));
  ed.addEventListener('keydown', e => { if (!img) return; if (e.key === 'Delete' || e.key === 'Backspace') { e.preventDefault(); remove(); } else if (!['Shift', 'Control', 'Alt', 'Meta', 'Tab'].includes(e.key)) pick(null); });
  ed.addEventListener('keyup', e => { if (!e.key.startsWith('Arrow')) return; const b = block(getSelection().anchorNode); if (b && alone(b)) pick($('img', b)); }); // reached with the arrow keys
  ed.addEventListener('input', () => place());
  ed.addEventListener('load', () => place(), true);
  new ResizeObserver(() => place()).observe(ed);

  ed.addEventListener('dragstart', e => { if (!e.target.matches?.('img')) return; drag = e.target; pick(null); e.dataTransfer.effectAllowed = 'move'; });
  ed.addEventListener('dragover', e => {
    if (!drag) return; e.preventDefault(); e.dataTransfer.dropEffect = 'move';
    const all = [...ed.childNodes].filter(n => !blank(n)), p = ed.parentNode.getBoundingClientRect();
    const rect = n => { const r = document.createRange(); r.selectNode(n); return n.nodeType === 1 ? n.getBoundingClientRect() : r.getBoundingClientRect(); }; // the first line typed has no paragraph of its own
    spot = all.find(n => rect(n).top + rect(n).height / 2 > e.clientY) || null; const y = spot ? rect(spot).top - 9 : rect(all[all.length - 1]).bottom + 7;
    line.hidden = false; line.style.top = y - p.top + 'px';
  });
  ed.addEventListener('drop', e => { if (!drag) return; e.preventDefault(); const pic = drag; drag = null; line.hidden = true; put(pic, spot); });
  ed.addEventListener('dragend', () => { drag = null; line.hidden = true; });
}
const saver = (r, x, done, extra) => ({ save: 'Save', done, said: x.id ? 'Saved.' : 'Added.', onSave: (v, d) => api('save', { ...v, ...(extra ? extra(d) : {}), id: x.id }, { r }), ...(x.id && { remove: 'It will also disappear from the website. This cannot be undone.', onRemove: () => api('delete', { id: x.id }, { r }) }) });
// Answers a customer by email from inside the enquiry, with the earlier replies above.
const replyBox = x => `<section class="reply" aria-labelledby="rp-t"><h3 id="rp-t">Reply by email</h3><div data-sent></div><label class="sr" for="rp">Your reply</label><textarea id="rp" rows="6" maxlength="5000" placeholder="Write your answer to ${esc(x.name)}"></textarea><span class="hint">Goes to ${esc(x.email)} in your designed email. “Hello ${esc(x.name)}” and the Isoko Agriconnect Ltd signature are added for you.</span><p class="err" role="alert" hidden></p><button type="button" class="btn" data-send>${ico('send')}Send reply</button></section>`;
const sentFirst = d => { if (d.unsent?.()) throw Error('You wrote a reply but have not sent it. Press “Send reply”, or clear the reply, and then save.'); return true; };
function wireReply(d, r, x, done) {
  const box = $('.reply', d), area = $('textarea', box), b = $('[data-send]', box), err = $('.err', box), list = $('[data-sent]', box);
  const show = all => { list.innerHTML = all.map(s => `<div class="sent"><p>${esc(s.body)}</p><span>${esc(s.admin_name)}, ${when(s.created_at)}</span></div>`).join(''); };
  d.unsent = () => area.value.trim(); area.addEventListener('input', e => e.stopPropagation()); // an unsent reply is checked on its own
  if (+x.replies) api('replies', undefined, { r, id: x.id }).then(o => show(o.replies)).catch(e => { list.innerHTML = `<p class="hint">Earlier replies did not load. ${esc(e.message)}</p>`; });
  b.onclick = async () => {
    if (!area.value.trim()) { err.textContent = 'Write your reply first.'; err.hidden = false; return area.focus(); }
    b.disabled = area.readOnly = true; err.hidden = true; const was = b.innerHTML; b.textContent = 'Sending…';
    try { const o = await api('reply', { id: x.id, body: area.value }, { r }); area.value = ''; show(o.replies); x.replies = o.replies.length; if (x.status !== o.status) { x.status = o.status; $('[name=status]', d).value = o.status; } done('Reply sent to ' + x.email); }
    catch (e) { if (!d.isConnected) return; err.textContent = e.message; err.hidden = false; }
    finally { b.disabled = area.readOnly = false; b.innerHTML = was; }
  };
}
const setStatus = (r, x, status) => api('status', { id: x.id, status }, { r });

const EDIT = {
  enquiries(x, done) {
    const admin = S.user.role === 'super_admin';
    const d = drawer('Enquiry ' + x.reference_no, facts({ Customer: x.name, Email: x.email, Phone: x.phone, Product: x.product_name || KINDS[x.category] || x.category, Quantity: x.quantity, Address: x.address, Message: x.message, Received: when(x.created_at) }) + reach(x) + replyBox(x) + statusPick('enquiries', x.status) + field('admin_notes', 'Private notes', x.admin_notes, { area: 4, hint: 'Only your team can see these.' }),
      { save: 'Save', done, onSave: v => sentFirst(d) && api('save', { ...v, id: x.id }, { r: 'enquiries' }), ...(admin && { remove: 'The customer’s details will be removed from the dashboard. This cannot be undone.', onRemove: () => api('delete', { id: x.id }, { r: 'enquiries' }) }) });
    wireReply(d, 'enquiries', x, done);
  },
  messages(x, done) {
    if (x.status === 'unread') setStatus('messages', x, 'read').then(() => { x.status = 'read'; done('Marked as read.'); }).catch(e => toast(e.message, true));
    const d = drawer(x.subject || 'Message from ' + x.name, facts({ From: x.name, Email: x.email, Phone: x.phone, Received: when(x.created_at), Message: x.message }) + reach(x) + replyBox(x) + statusPick('messages', x.status === 'unread' ? 'read' : x.status),
      { save: 'Save', done, onSave: v => sentFirst(d) && setStatus('messages', x, v.status), ...(S.user.role === 'super_admin' && { remove: 'The message will be removed from the dashboard. This cannot be undone.', onRemove: () => api('delete', { id: x.id }, { r: 'messages' }) }) });
    wireReply(d, 'messages', x, done);
  },
  products(x, done) {
    if (!write('products')) return void drawer(x.title, `<div class="field pic">${thumb(x.image, 'products')}</div>` + facts({ Category: KINDS[x.category], Description: x.description, Status: STATUS[x.status][0] }));
    wirePhoto(drawer(x.id ? 'Edit product' : 'Add product', photoField(x.image) + field('title', 'Product name', x.title, { need: 1 }) + pick('category', 'Category', KINDS, x.category) + field('description', 'Description', x.description, { area: 5, need: 1, hint: 'Say the quality, pack size and where it is.' }) + statusPick('products', x.status || 'published'), saver('products', x, done)));
  },
  async articles(x, done) {
    let content = ''; if (x.id) try { content = (await api('article', undefined, { id: x.id })).content; } catch (e) { return toast(e.message, true); }
    const html = content.replace(/(<img[^>]*\ssrc=")(uploads|assets)\//g, '$1../$2/');
    if (!write('articles')) return void drawer(x.title, facts({ Topic: TOPICS[x.category], Status: STATUS[x.status][0], Summary: x.excerpt, 'Photo caption': x.image_caption }) + `<div class="editor">${html}</div>`, { wide: 1 });
    const tool = (c, i, l) => `<button type="button" class="icon-btn" data-c="${c}" aria-label="${l}" title="${l}">${ico(i)}</button>`;
    const d = drawer(x.id ? 'Edit article' : 'Add article', photoField(x.image, 'Cover photo') + field('image_caption', 'Photo caption', x.image_caption, { max: 200, hint: 'Optional. Say what the photo shows, and who took it if it is not yours.' }) + field('title', 'Title', x.title, { need: 1 }) + pick('category', 'Topic', TOPICS, x.category) + field('excerpt', 'Short summary', x.excerpt, { area: 2, max: 1000, hint: 'One or two sentences shown on the article card.' }) +
      `<div class="field"><span class="lab" id="ed-l">Article text</span><div class="bar" role="toolbar" aria-label="Text formatting">${tool('bold', 'bold', 'Bold')}${tool('italic', 'italic', 'Italic')}${tool('h2', 'heading', 'Heading')}${tool('insertUnorderedList', 'ul', 'Bulleted list')}${tool('insertOrderedList', 'ol', 'Numbered list')}${tool('blockquote', 'quote', 'Quote')}${tool('link', 'link', 'Link')}${tool('photo', 'photo', 'Add photo')}</div><div class="editor" contenteditable="true" role="textbox" aria-multiline="true" aria-labelledby="ed-l">${html}</div><span class="hint">To move or delete a photo in the text, press it. On a computer you can also drag it to a new place.</span></div>` + statusPick('articles', x.status || 'draft') + (x.publish_at ? `<p class="hint">Publish date set earlier: ${when(x.publish_at)}</p>` : ''),
      { wide: 1, ...saver('articles', x, done, d => ({ content: $('.editor', d).textContent.trim() || $('.editor img', d) ? $('.editor', d).innerHTML : '' })) });
    wirePhoto(d); const ed = $('.editor', d), run = (c, v) => { ed.focus(); document.execCommand(c, false, v); d.touch(); }; document.execCommand('defaultParagraphSeparator', false, 'p');
    photoTools(ed, d);
    ed.onpaste = e => { e.preventDefault(); document.execCommand('insertText', false, e.clipboardData.getData('text/plain')); };
    $('.bar', d).onmousedown = e => e.preventDefault();
    $('.bar', d).onclick = e => {
      const c = e.target.closest('button')?.dataset.c, sel = getSelection(), range = sel.rangeCount && ed.contains(sel.anchorNode) ? sel.getRangeAt(0).cloneRange() : null, back = () => { ed.focus(); if (range) { sel.removeAllRanges(); sel.addRange(range); } };
      if (!c) return; if (c === 'h2' || c === 'blockquote') return run('formatBlock', document.queryCommandValue('formatBlock') === c ? 'p' : c);
      if (c === 'link') return linkBox(!range || range.collapsed).then(u => { if (u) { back(); run('createLink', u); } });
      if (c === 'photo') return choosePhoto(async f => { toast('Adding the photo…'); const p = await sendPhoto(f); back(); run('insertHTML', `<p><img src="../${esc(p)}" alt=""></p><p><br></p>`); toast('Photo added.'); });
      run(c);
    };
  },
  comments(x, done) {
    drawer('Comment from ' + x.name, facts({ Article: x.article_title, Name: x.name, Email: x.email, Comment: x.comment, Received: when(x.created_at) }) + statusPick('comments', x.status) + '<p class="hint">“On website” shows the comment under the article. The email address is never shown.</p>',
      { save: 'Save', done, onSave: v => setStatus('comments', x, v.status), remove: 'This cannot be undone.', onRemove: () => api('delete', { id: x.id }, { r: 'comments' }) });
  },
  testimonials(x, done) {
    if (!write('testimonials')) return void drawer(x.name, facts({ Occupation: x.role, Testimonial: x.quote, Status: STATUS[x.status][0] }));
    wirePhoto(drawer(x.id ? 'Edit testimonial' : 'Add testimonial', field('name', 'Name', x.name, { need: 1, max: 150 }) + field('role', 'Occupation', x.role, { max: 150, hint: 'For example: Maize farmer, Kayonza' }) + field('quote', 'Testimonial', x.quote, { area: 5, max: 2000, need: 1 }) + photoField(x.image) + statusPick('testimonials', x.status || 'pending'), saver('testimonials', x, done)));
  },
  partners(x, done) {
    if (!write('partners')) return void drawer(x.name, `<div class="field pic">${thumb(x.image, 'partners')}</div>` + facts({ Website: x.website, Status: STATUS[x.status][0] }));
    const d = drawer(x.id ? 'Edit partner' : 'Add partner', photoField(x.image, 'Logo') + '<p class="hint">Any shape or size works. Empty space around the logo is removed on the website. Only use logos you have permission to show.</p>' + field('name', 'Partner name', x.name, { need: 1, max: 150 }) + field('website', 'Website', x.website, { max: 255, hint: 'Optional. Visitors who press the logo go there.' }) + field('sort_order', 'Order', x.sort_order ?? 0, { type: 'number', max: 3, hint: 'Lower numbers come first.' }) + statusPick('partners', x.status || 'published'), saver('partners', x, done));
    d.classList.add('logos'); wirePhoto(d);
  },
};
function linkBox(none) {
  return new Promise(ok => { const d = document.createElement('dialog'); d.className = 'ask'; const end = v => { d.close(); d.remove(); ok(v); };
    d.innerHTML = none ? '<h2>Select some words first</h2><p>Mark the words that should become a link, then press the link button.</p><div class="acts"><button class="btn" data-n>OK</button></div>' : `<form><h2>Add a link</h2><p class="err" hidden></p><div style="margin-top:16px">${field('url', 'Web address', 'https://', { max: 500, need: 1 })}</div><div class="acts"><button type="button" class="btn soft" data-n>Cancel</button><button class="btn" type="submit">Add link</button></div></form>`;
    d.oncancel = e => { e.preventDefault(); e.stopPropagation(); end(null); }; document.body.append(d); d.showModal(); $('[data-n]', d).onclick = () => end(null); const f = $('form', d); if (f) onSubmit(f, async v => { if (!/^(https?:\/\/[^\s.]+\.\S+|mailto:\S+|tel:\S+)$/i.test(v.url.trim())) throw Error('Start the address with https://'); end(v.url.trim()); }); });
}

/* Website text */
async function website() {
  const t = turn, m = $('#main'); m.innerHTML = head('Website text', 'Change the words on your homepage and at the top of each page.') + '<div id="web"><p class="muted">Loading…</p></div>'; let d;
  try { d = await api('website'); } catch (e) { return t === turn && trouble($('#web'), e, website); } if (t !== turn) return;
  $('#web').innerHTML = `<section class="panel"><div class="panel-head"><h2>Homepage</h2></div>${d.fields.length ? `<form class="pad"><p class="err" role="alert" hidden></p>${d.fields.map(f => field('t' + f.id, f.field_label, f.field_value, { area: f.field_type === 'textarea' ? 3 : 0, max: f.field_type === 'textarea' ? 2000 : 190, need: 1 })).join('')}<button class="btn" type="submit">Save homepage text</button></form>` : '<p class="pad muted">No homepage text can be changed from here yet.</p>'}</section><h2 class="section-gap">Top of each page</h2><div class="pages">${d.categories.map(c => `<button data-id="${c.id}">${c.image ? `<img src="${esc(src(c.image))}" alt="" loading="lazy">` : ''}<b>${esc(c.title)}</b><span>${c.content_type === 'marketplace' ? 'Marketplace' : 'Knowledge Hub'}</span></button>`).join('')}</div>`;
  const f = $('#web form'); if (f) onSubmit(f, async v => { const r = await api('website', { fields: Object.fromEntries(Object.entries(v).map(([k, x]) => [k.slice(1), x])) }); toast(r.changed ? 'Saved. The homepage is updated.' : 'Nothing had changed.'); });
  $('#web .pages').onclick = e => { const b = e.target.closest('button'), x = b && d.categories.find(c => c.id == b.dataset.id); if (x) wirePhoto(drawer(x.title, photoField(x.image, 'Photo at the top') + field('title', 'Page title', x.title, { need: 1 }) + field('caption', 'Introduction', x.caption, { area: 3, max: 1000 }), { save: 'Save', done: msg => { toast(msg); website(); }, onSave: v => api('category', { ...v, id: x.id }) })); };
}

/* Team and roles */
async function team() {
  const t = turn, m = $('#main'); m.innerHTML = head('Team and roles', 'Give each person their own account, with only the access they need.', `<button class="btn" id="add">${ico('plus')}Add person</button>`) + '<section class="panel" id="rows"><p class="muted pad">Loading…</p></section><h2 class="section-gap">What each role can do</h2><section class="panel"><ul class="rows">' + Object.values(S.roles).map(r => `<li><span><b>${esc(r.label)}</b><br><span class="muted">${esc(r.about)}</span></span></li>`).join('') + '</ul></section>';
  $('#add').onclick = () => person({}); let d; try { d = await api('team'); } catch (e) { return t === turn && trouble($('#rows'), e, team); } if (t !== turn) return;
  $('#rows').innerHTML = `<table class="list"><thead><tr><th scope="col">Person</th><th scope="col">Role</th><th scope="col">Last signed in</th><th scope="col">Account</th></tr></thead><tbody>${d.items.map(x => `<tr><td>${main(x, x.name + (x.id == S.user.id ? ' (you)' : ''), x.email, `<span class="avatar" aria-hidden="true">${esc([...x.name][0]?.toUpperCase())}</span>`)}</td><td>${esc(S.roles[x.role]?.label || x.role || 'No role')}</td><td class="muted nowrap" data-l="Last signed in">${when(x.last_login)}</td><td>${+x.is_active ? '<span class="tag good">Active</span>' : '<span class="tag bad">Paused</span>'}</td></tr>`).join('')}</tbody></table>`;
  $('#rows').onclick = e => { const b = e.target.closest('[data-open]'); if (b) person(d.items.find(x => x.id == b.dataset.open)); };
}
function person(x) {
  const me = x.id == S.user.id && x.id, fresh = !x.id;
  const d = drawer(fresh ? 'Add person' : me ? 'Your account' : 'Edit ' + x.name, field('name', 'Name', x.name, { need: 1, max: 120 }) + field('email', 'Email', x.email, { type: 'email', need: 1, hint: 'They sign in with this.' }) +
    `<span class="lab" id="role-l">Role</span><div class="roles" role="radiogroup" aria-labelledby="role-l">${Object.entries(S.roles).map(([k, r]) => `<label><input type="radio" name="role" value="${k}" required ${k === x.role ? 'checked' : ''} ${me ? 'disabled' : ''}>${esc(r.label)}<span>${esc(r.about)}</span></label>`).join('')}</div>` +
    (me ? '<p class="hint" style="margin:-8px 0 19px">You cannot change your own role. Another administrator can.</p>' : `<label class="tick"><input type="checkbox" name="is_active" ${fresh || +x.is_active ? 'checked' : ''}><span>Account is active<span class="hint">Untick to stop this person signing in. Their past work is kept.</span></span></label>`) +
    `<div class="field"><label for="f-password">${fresh ? 'Password' : 'New password'}</label><input id="f-password" name="password" type="text" minlength="12" maxlength="72" autocomplete="off" spellcheck="false" ${fresh ? 'required' : ''}><span class="hint">${fresh ? 'At least 12 characters. Share it privately and ask them to change it under their name in the menu.' : 'Leave empty to keep the current one. Setting a new one signs them out.'}</span><button type="button" class="btn soft" id="gen" style="margin-top:10px">${ico('key')}Suggest a password</button></div>`,
    { save: fresh ? 'Add person' : 'Save', said: fresh ? 'Person added.' : 'Saved.', done: async msg => { toast(msg); if (me) { const r = await api('me'); S.user = r.user; shell(); route(); } else team(); }, onSave: v => api('user', { ...v, id: x.id, role: me ? x.role : v.role, is_active: me ? true : 'is_active' in v }) });
  $('#gen', d).onclick = () => { const a = 'abcdefghjkmnpqrstuvwxyz23456789', out = []; while (out.length < 16) for (const b of crypto.getRandomValues(new Uint8Array(32))) if (b < 248 && out.length < 16) out.push(a[b % 31]); $('#f-password', d).value = out.join('').replace(/(.{4})(?=.)/g, '$1-'); d.touch(); };
}
function account() {
  drawer('Change your password', `<p class="muted" style="margin-bottom:20px">${esc(S.user.email)} · ${esc(S.user.role_label)}</p>` + field('current', 'Current password', '', { type: 'password', need: 1, max: 72, auto: 'current-password' }) + field('password', 'New password', '', { type: 'password', need: 1, min: 12, max: 72, auto: 'new-password', hint: 'At least 12 characters. Other devices will be signed out.' }) + field('again', 'New password again', '', { type: 'password', need: 1, max: 72, auto: 'new-password' }),
    { save: 'Change password', said: 'Password changed.', done: toast, onSave: async v => { if (v.password !== v.again) throw Error('The two new passwords are not the same.'); await api('password', { current: v.current, password: v.password }); } });
}

/* Settings */
async function settings() {
  const t = turn, m = $('#main'); m.innerHTML = head('Settings', 'Email alerts, visitor statistics and backups.') + '<div id="set"><p class="muted">Loading…</p></div>'; let d;
  try { d = await api('settings'); } catch (e) { return t === turn && trouble($('#set'), e, settings); } if (t !== turn) return;
  $('#set').innerHTML = `<section class="panel"><form class="pad"><p class="err" role="alert" hidden></p><label class="tick"><input type="checkbox" name="alerts" ${d.alerts ? 'checked' : ''}><span>Email us when someone sends an enquiry, message or comment<span class="hint">You can answer from the dashboard, so your reply is kept with the enquiry.</span></span></label><label class="tick"><input type="checkbox" name="confirm" ${d.confirm ? 'checked' : ''}><span>Email customers to say their enquiry arrived<span class="hint">Sent straight after they use a form on the website.</span></span></label>${field('email', 'Send alerts to', d.email, { type: 'email', need: 1 })}${field('ga4', 'Google Analytics ID', d.ga4, { max: 20, hint: 'Optional. Looks like G-ABC123XYZ. Your dashboard counts visitors without it.' })}<div class="head acts" style="margin:0"><button class="btn" type="submit">Save settings</button><button class="btn soft" type="button" id="mail">${ico('messages')}Send test email</button></div></form></section>
  <h2 class="section-gap">Backup</h2><section class="panel pad"><p style="max-width:64ch;margin-bottom:16px">Download a copy of your products, articles, enquiries and accounts. Do this once a month and keep it private, because it contains customer details. Photos are not included: they are in the “uploads” folder on Hostinger.</p><a class="btn soft" href="api.php?a=backup" id="bak">${ico('down')}Download backup</a></section>`;
  onSubmit($('#set form'), async v => { await api('settings', { ...v, alerts: 'alerts' in v }); toast('Settings saved.'); });
  $('#mail').onclick = async e => { const b = e.currentTarget; b.disabled = true; try { toast('Sent to ' + (await api('test_email', {})).email + '. Check your inbox and spam folder.'); } catch (x) { toast(x.message, true); } b.disabled = false; };
}

/* Activity log */
async function activity(page = 1) {
  const t = turn, m = $('#main'); m.innerHTML = head('Activity log', 'Who did what, newest first.') + '<section class="panel" id="rows"><p class="muted pad">Loading…</p></section>'; let d;
  try { d = await api('activity', undefined, { page }); } catch (e) { return t === turn && trouble($('#rows'), e, () => activity(page)); } if (t !== turn) return;
  const where = x => x.entity_type ? (NAMES[x.entity_type] || LISTS[x.entity_type]?.name || x.entity_type.replace(/_/g, ' ')) : '';
  $('#rows').innerHTML = d.items.length ? `<table class="list"><thead><tr><th scope="col">What happened</th><th scope="col">Where</th><th scope="col">When</th></tr></thead><tbody>${d.items.map(x => `<tr><td><b>${esc(x.name || 'Visitor')}</b> ${esc(x.action)}${x.details ? `<span class="sub">${esc(x.details)}</span>` : ''}</td><td>${esc(where(x))}</td><td class="muted nowrap">${when(x.created_at)}</td></tr>`).join('')}</tbody></table>${d.pages > 1 ? `<div class="pager"><button class="icon-btn" data-go="${page - 1}" aria-label="Newer" ${page < 2 ? 'disabled' : ''}>${ico('left')}</button>Page ${page} of ${d.pages}<button class="icon-btn" data-go="${page + 1}" aria-label="Older" ${page >= d.pages ? 'disabled' : ''}>${ico('right')}</button></div>` : ''}` : '<p class="pad muted">Nothing recorded yet.</p>';
  $('#rows').onclick = e => { const b = e.target.closest('[data-go]'); if (b) activity(+b.dataset.go); };
}

start().catch(e => { app.innerHTML = '<div></div>'; S.user = {}; trouble(app.firstChild, e, () => location.reload()); });
})();

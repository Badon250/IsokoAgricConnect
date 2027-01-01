/* Entrance animations that play every time something scrolls into view, going down or up.
   Content stays fully visible if this file fails to load, or if the visitor has asked
   their device to reduce motion. */
(() => {
  const groups = [
    '.hero-copy>*', '.page-hero .container>*', '.section-heading', '.about-values-heading', '.list-head', '.tabs', '#marketplace .row>*', '#services .row>*',
    '.services-grid>*', '#how .row>*', '.about-values-grid>*', '#knowledge .row>*', '#knowledge-categories .row>*', '#product-list>*', '#knowledge-article-list>*',
    '.partner-types>*', '.partner-strip', '.partner-cta', '.testimonial-slider', '.contact-panel', '.feature-panel',
    '.product-enquiry-card', '.catalogue-empty', '.knowledge-empty'
  ].join(',');
  let io, added;
  const timers = new WeakMap();
  const play = el => {
    if (!el.classList.contains('reveal') || el.classList.contains('is-in')) return;
    // Cards side by side arrive one after another. Stacked cards on a phone arrive as you reach them.
    const row = [...el.parentElement.children].filter(x => x.offsetTop === el.offsetTop);
    el.style.setProperty('--delay', Math.min(row.indexOf(el), 4) * 110 + 'ms');
    el.classList.add('is-in');
    timers.set(el, setTimeout(() => el.classList.remove('reveal', 'from-top', 'is-in'), 1900));
  };
  // Out of sight: get ready to come in again from the side the visitor will return from.
  const rest = (el, above) => {
    clearTimeout(timers.get(el));
    el.classList.remove('is-in');
    el.classList.add('reveal');
    el.classList.toggle('from-top', above);
  };
  window.isokoMotion = () => {
    io?.disconnect(); added?.disconnect();
    if (!('IntersectionObserver' in window) || matchMedia('(prefers-reduced-motion:reduce)').matches) return;
    io = new IntersectionObserver(entries => entries.forEach(e => {
      const el = e.target, figure = el.matches('.trust-figure');
      if (!e.isIntersecting) { if (figure) el.dataset.away = 1; else if (e.boundingClientRect.height) rest(el, e.boundingClientRect.top < 0); }
      else if (figure) { if (!el.dataset.end || el.dataset.away) count(el); delete el.dataset.away; }
      else if (e.intersectionRatio >= 0.12 || e.intersectionRect.height > 120) play(el);
    }), { threshold: [0, 0.12, 0.3] });
    const watch = () => document.querySelectorAll(groups + ',.trust-figure').forEach(el => io.observe(el));
    watch();
    // Products and articles arrive a moment after the page does.
    added = new MutationObserver(watch);
    document.querySelectorAll('#product-list,#knowledge-article-list').forEach(el => added.observe(el, { childList: true }));
  };
  function count(el) {
    const end = +(el.dataset.end ||= parseInt(el.textContent, 10) || 0), t0 = performance.now();
    if (!end) return;
    const run = el.dataset.run = String(t0);
    const step = t => {
      if (el.dataset.run !== run) return;
      const k = Math.min(Math.max(t - t0, 0) / 1400, 1);
      el.textContent = Math.round(end * (1 - (1 - k) ** 3));
      if (k < 1) requestAnimationFrame(step);
    };
    requestAnimationFrame(step);
  }
  addEventListener('scroll', () => document.querySelector('.isoko-navbar')?.classList.toggle('is-stuck', scrollY > 40), { passive: true });
  document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', window.isokoMotion) : window.isokoMotion();
})();

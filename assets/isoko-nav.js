// Opens and closes the main menu.
(() => {
  const nav = document.querySelector('.site-nav');
  if (!nav) return;
  const toggle = nav.querySelector('.site-nav-toggle'), groups = [...nav.querySelectorAll('.site-nav-group')];
  const wide = matchMedia('(min-width:1200px)');
  const set = (group, open) => { group.classList.toggle('is-open', open); group.querySelector('button').setAttribute('aria-expanded', open); };
  const only = group => groups.forEach(g => set(g, g === group));
  const panel = open => {
    nav.classList.toggle('is-open', open);
    document.body.classList.toggle('has-open-menu', open);
    toggle.setAttribute('aria-expanded', open);
    toggle.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    if (!wide.matches) only(open ? groups.find(g => g.querySelector('.is-current')) : null);
  };
  toggle.addEventListener('click', () => panel(!nav.classList.contains('is-open')));

  groups.forEach(group => {
    let timer, hovered = 0;
    group.addEventListener('pointerenter', e => {
      if (!wide.matches || e.pointerType !== 'mouse') return;
      clearTimeout(timer);
      if (!group.classList.contains('is-open')) { hovered = Date.now(); only(group); }
    });
    group.addEventListener('pointerleave', e => {
      if (wide.matches && e.pointerType === 'mouse') timer = setTimeout(() => set(group, false), 180);
    });
    group.querySelector('button').addEventListener('click', () => {
      if (Date.now() - hovered < 400) return; // the mouse opened it just now, so this click must not close it
      only(group.classList.contains('is-open') ? null : group);
    });
    group.addEventListener('focusout', e => { if (wide.matches && e.relatedTarget && !group.contains(e.relatedTarget)) set(group, false); });
  });

  nav.addEventListener('click', e => { if (e.target.closest('a')) { panel(false); only(null); } });
  document.addEventListener('click', e => { if (e.target === nav || !nav.contains(e.target)) { only(null); if (nav.classList.contains('is-open')) panel(false); } });
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    const open = groups.find(g => g.classList.contains('is-open'));
    if (wide.matches && open) { const inside = open.contains(document.activeElement); set(open, false); if (inside) open.querySelector('button').focus(); }
    else if (nav.classList.contains('is-open')) { panel(false); toggle.focus(); }
  });
  wide.addEventListener('change', () => { panel(false); only(null); });

  const stuck = () => nav.classList.toggle('is-stuck', scrollY > 40);
  addEventListener('scroll', stuck, { passive: true }); stuck();
})();

// Fills the title, introduction and photo at the top of each category page from the dashboard.
document.addEventListener('DOMContentLoaded', async () => {
  const file = location.pathname.split('/').pop().replace('.html', ''), hero = document.querySelector('.page-hero');
  const type = document.querySelector('[data-knowledge-category]') ? 'knowledge' : document.getElementById('product-list') ? 'marketplace' : null;
  if (!type || !hero) return;
  try {
    const d = await (await fetch('api/index.php?action=public_categories&type=' + type)).json(), c = (d.categories || []).find(x => x.slug === file);
    if (!c) return;
    const h = hero.querySelector('h1'), p = hero.querySelector('h1 + p'), img = hero.querySelector('.hero-photo img');
    if (h) h.textContent = c.title;
    if (p && c.caption) p.textContent = c.caption;
    if (img && c.image && img.getAttribute('src') !== c.image) img.src = c.image;
  } catch (e) { /* the page keeps its built-in text */ }
});

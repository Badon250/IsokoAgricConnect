// Shows the partner logos added in the dashboard. Until there are some, the placeholders in index.html stay.
document.addEventListener('DOMContentLoaded', async () => {
  const track = document.querySelector('#partner-strip .partner-track');
  if (!track) return;
  let partners = [];
  try { partners = (await (await fetch('api/index.php?action=public_partners')).json()).partners || []; } catch (e) { /* the placeholders stay */ }
  if (!partners.length) return;
  // copy = a repeat that only keeps the strip moving, hidden from screen readers and the Tab key.
  const tile = (p, copy) => {
    const el = document.createElement(p.website ? 'a' : 'div'), img = document.createElement('img');
    el.className = 'partner-logo';
    if (p.website) { el.href = p.website; el.target = '_blank'; el.rel = 'noopener'; }
    if (copy) { el.setAttribute('aria-hidden', 'true'); el.tabIndex = -1; }
    img.src = p.logo; img.alt = copy ? '' : p.name;
    el.append(img);
    return el;
  };
  // One set must be wider than the strip, so a few logos are repeated until there are at least six.
  const set = second => {
    const el = document.createElement('div');
    el.className = 'partner-set';
    if (second) el.setAttribute('aria-hidden', 'true');
    for (let n = 0; n < Math.max(partners.length, 6); n++) el.append(tile(partners[n % partners.length], second || n >= partners.length));
    return el;
  };
  track.replaceChildren(set(false), set(true));
  track.style.animationDuration = Math.max(partners.length, 6) * 5 + 's';
});

// Shows the partner logos added in the dashboard. Until there are some, the placeholders in index.html stay.
// A logo can be any shape or size: empty space around it is trimmed and its box takes the logo's own shape.
document.addEventListener('DOMContentLoaded', async () => {
  const track = document.querySelector('#partner-strip .partner-track');
  if (!track) return;
  let partners = [];
  try { partners = (await (await fetch('api/index.php?action=public_partners')).json()).partners || []; } catch (e) { /* the placeholders stay */ }
  const logos = (await Promise.all(partners.map(prepare))).filter(Boolean); // a picture that will not open is left out
  if (!logos.length) return;

  // copy = a repeat that only keeps the strip moving, hidden from screen readers and the Tab key.
  const tile = (p, copy) => {
    const el = document.createElement(p.website ? 'a' : 'div'), img = document.createElement('img');
    el.className = 'partner-logo';
    if (p.website) { el.href = p.website; el.target = '_blank'; el.rel = 'noopener'; }
    if (copy) { el.setAttribute('aria-hidden', 'true'); el.tabIndex = -1; }
    if (p.back) el.style.background = el.style.borderColor = p.back;
    img.src = p.src; img.alt = copy ? '' : p.name;
    // Wide logos are made a little lower, so that every logo looks about equally big.
    img.style.height = Math.min(1, Math.sqrt(1.6 / p.shape)) * 100 + '%';
    img.style.aspectRatio = p.shape;
    el.append(img);
    return el;
  };
  const first = document.createElement('div');
  first.className = 'partner-set';
  logos.forEach(p => first.append(tile(p, false)));
  track.replaceChildren(first);
  // One set must be wider than the widest strip, so a few logos are repeated until it is.
  const round = first.offsetWidth, repeats = Math.max(0, Math.ceil(1400 / round) - 1);
  for (let n = 0; n < repeats; n++) logos.forEach(p => first.append(tile(p, true)));
  const second = document.createElement('div');
  second.className = 'partner-set';
  second.setAttribute('aria-hidden', 'true');
  for (let n = 0; n <= repeats; n++) logos.forEach(p => second.append(tile(p, true)));
  track.append(second);
  track.style.animationDuration = first.offsetWidth / 42 + 's'; // the same speed however many logos there are

  async function prepare(p) {
    const img = new Image();
    img.src = p.logo;
    try { await img.decode(); } catch (e) { return null; }
    const whole = { ...p, src: p.logo, shape: img.naturalWidth / img.naturalHeight || 1 };
    try { return { ...whole, ...await trimLogo(img) }; } catch (e) { return whole; } // for example a picture from another website
  }
});

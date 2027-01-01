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
    try { return { ...whole, ...await trim(img) }; } catch (e) { return whole; } // for example a picture from another website
  }

  // Finds the logo inside the picture by looking for what differs from the background in the corners.
  async function trim(img) {
    const W = img.naturalWidth, H = img.naturalHeight, k = Math.min(1, 300 / Math.max(W, H));
    const w = Math.max(1, Math.round(W * k)), h = Math.max(1, Math.round(H * k));
    const draw = (cw, ch, ...at) => { const c = document.createElement('canvas'); c.width = cw; c.height = ch; const pen = c.getContext('2d'); pen.drawImage(img, ...at); return [c, pen]; };
    const px = draw(w, h, 0, 0, w, h)[1].getImageData(0, 0, w, h).data, at = (x, y) => px.subarray((y * w + x) * 4, (y * w + x) * 4 + 4);
    const corners = [at(0, 0), at(w - 1, 0), at(0, h - 1), at(w - 1, h - 1)], clear = corners.every(c => c[3] < 20);
    const back = [0, 1, 2].map(i => Math.round(corners.reduce((sum, c) => sum + c[i], 0) / 4));
    const far = c => Math.max(...back.map((b, i) => Math.abs(b - c[i])));
    if (!clear && corners.some(c => c[3] < 250 || far(c) > 24)) return {}; // no plain background, so show the picture as it is
    const cols = new Uint32Array(w), rows = new Uint32Array(h);
    let light = 0, count = 0;
    for (let y = 0; y < h; y++) for (let x = 0; x < w; x++) {
      const c = at(x, y);
      if (clear ? c[3] < 40 : far(c) < 48) continue;
      cols[x]++; rows[y]++; count++; light += (c[0] * 299 + c[1] * 587 + c[2] * 114) / 1000;
    }
    const used = n => n > 0, x0 = cols.findIndex(used), y0 = rows.findIndex(used), x1 = cols.findLastIndex(used), y1 = rows.findLastIndex(used);
    if (!count) return {};
    const sx = Math.max(0, (x0 - 1) / k), sy = Math.max(0, (y0 - 1) / k), sw = Math.min(W, (x1 + 2) / k) - sx, sh = Math.min(H, (y1 + 2) / k) - sy;
    const size = Math.min(1, 800 / Math.max(sw, sh)), cw = Math.max(1, Math.round(sw * size)), ch = Math.max(1, Math.round(sh * size));
    const blob = await new Promise(done => draw(cw, ch, sx, sy, sw, sh, 0, 0, cw, ch)[0].toBlob(done));
    if (!blob) return {};
    // The box takes the logo's own background. White logos on a clear background get a dark box, or nobody could see them.
    return { src: URL.createObjectURL(blob), shape: cw / ch, back: clear ? (light / count > 215 ? '#123f2c' : '') : `rgb(${back})` };
  }
});

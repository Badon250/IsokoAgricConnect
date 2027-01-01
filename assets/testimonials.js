// Shows the testimonials published in the dashboard. Until there are some, the invitation in the page stays.
document.addEventListener('DOMContentLoaded', async () => {
  let items = [];
  try { items = (await (await fetch('api/index.php?action=public_testimonials')).json()).testimonials || []; } catch (e) { /* the invitation stays */ }
  const add = (parent, tag, name, text) => { const el = document.createElement(tag); if (name) el.className = name; if (text) el.textContent = text; parent.append(el); return el; };
  const pictures = await Promise.all(items.map(x => x.photo ? picture(x.photo) : null));

  document.querySelectorAll('[data-testimonials]').forEach(root => {
    const track = root.querySelector('.testimonial-track'), empty = root.querySelector('.testimonial-empty');
    if (empty) empty.hidden = items.length > 0;
    if (!items.length) return;
    const fill = set => items.forEach((x, i) => set.append(card(x, pictures[i])));
    const first = add(track, 'div', 'testimonial-set');
    fill(first);
    if (items.length === 1) { track.classList.add('is-single'); return; }
    if (first.offsetWidth - 22 <= root.clientWidth) return; // they all fit, so nothing needs to move
    const second = add(track, 'div', 'testimonial-set');
    second.setAttribute('aria-hidden', 'true');
    fill(second);
    track.style.animationDuration = first.offsetWidth / 42 + 's';
    track.classList.add('is-moving');
  });

  function card(item, pic) {
    const el = document.createElement('figure');
    el.className = 'testimonial-card';
    // The quotation marks are added here, so any that were typed in the dashboard are taken off first.
    const words = item.quote.trim().replace(/^["\u201c\u201d\u00ab]+\s*|\s*["\u201c\u201d\u00bb]+$/g, '');
    add(el, 'blockquote', 'testimonial-quote', '\u201c' + words + '\u201d');
    const person = add(el, 'figcaption', 'testimonial-person'), photo = add(person, 'span', 'testimonial-photo');
    photo.setAttribute('aria-hidden', 'true');
    if (pic) {
      const img = add(photo, 'img');
      img.src = pic.src; img.alt = '';
      if (pic.inset) { // a logo: the whole of it fits inside the circle
        const across = 54 / Math.hypot(pic.shape, 1);
        photo.classList.add('is-logo');
        photo.style.background = pic.back || '#fff';
        img.style.height = across + 'px'; img.style.width = across * pic.shape + 'px';
      }
    } else { // no picture, so show a contact icon
      photo.classList.add('is-empty');
      photo.innerHTML = '<svg viewBox="0 0 24 24" fill="currentColor"><circle cx="12" cy="8" r="4.2"/><path d="M12 14c-4.700 0-8 2.600-8 6v.5h16V20c0-3.400-3.300-6-8-6z"/></svg>';
    }
    const who = add(person, 'span', 'testimonial-name');
    add(who, 'strong', '', item.name);
    add(who, 'span', '', item.role || 'IsokoAgriconnect community');
    return el;
  }

  async function picture(src) {
    const img = new Image();
    img.src = src;
    try { await img.decode(); } catch (e) { return null; }
    try { const logo = await trimLogo(img); if (logo.inset) return logo; } catch (e) { /* shown as it is */ }
    return { src };
  }
});

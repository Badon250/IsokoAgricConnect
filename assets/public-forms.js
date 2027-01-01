// The contact form and the product enquiry form: sends them, then shows a popup that says it worked.
document.addEventListener('DOMContentLoaded', () => {
  const forms = document.querySelectorAll('#contact-form,form.isoko-enquiry');
  // Gets ready while the visitor is still typing, so sending does not feel slower.
  forms.forEach(form => form.addEventListener('focusin', () => { guard.ready().catch(() => {}); }));
  forms.forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const product = form.dataset.kind === 'Individual product enquiry', values = Object.fromEntries(new FormData(form).entries());
    const result = form.querySelector('.form-result'), button = form.querySelector('[type=submit]');
    if (button.disabled) return;
    button.disabled = true; result.textContent = 'Sending…';
    try {
      let response, data;
      try { for (let turn = 0; turn < 2; turn++) { const pass = await guard.ready(); response = await fetch('api/index.php?action=submit', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, ...pass, kind: product ? 'product_enquiry' : 'message' }) }); data = await response.json(); if (response.ok || response.status === 409) guard.forget(); if (response.status !== 409) break; } }
      catch (x) { throw new Error('Your enquiry was not sent. Check your internet connection and try again, or call us.'); }
      if (!response.ok || !data.ok) throw new Error(data.error || 'Your enquiry was not sent. Please try again.');
      result.textContent = ''; form.reset(); sent(values, data, button);
    } catch (err) { result.textContent = err.message; } finally { button.disabled = false; }
  }));

  // Keeps robots out: the server gives a pass, and this browser solves a small sum for it. Visitors see nothing. The other half is in api/index.php.
  const guard = (() => {
    let now = null, born = 0;
    const make = async () => {
      const r = await fetch('api/index.php?action=form_pass', { cache: 'no-store' }), d = await r.json(); if (!r.ok || !d.ok) throw new Error('No pass');
      const got = performance.now(); let n = 0;
      for (let found = false; !found;) {
        for (const stop = performance.now() + 12; performance.now() < stop;) if ((sha256(d.pass + ':' + n) >>> (32 - d.work)) === 0) { found = true; break; } else n++;
        if (!found) await new Promise(f => setTimeout(f)); // lets the page stay smooth
      }
      const left = d.wait * 1000 + 1000 - (performance.now() - got); if (left > 0) await new Promise(f => setTimeout(f, left));
      return { pass: d.pass, sum: n };
    };
    return {
      ready() { if (now && Date.now() - born > 5400000) now = null; if (!now) { born = Date.now(); const mine = now = make(); mine.catch(() => { if (now === mine) now = null; }); } return now; },
      forget() { now = null; }
    };
  })();

  function sent(values, data, back) {
    const box = document.createElement('dialog');
    box.className = 'sent-box'; box.setAttribute('aria-labelledby', 'sent-title');
    box.innerHTML = '<div class="sent-tick"><svg viewBox="0 0 24 24" aria-hidden="true" fill="none" stroke="currentColor" stroke-width="2.6" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.500 4.500 4.500L19 7.500"/></svg></div><h2 id="sent-title">Your enquiry was sent successfully</h2><p class="sent-text"></p><p class="sent-ref" hidden>Your reference<strong></strong></p><p class="sent-mail"></p><form method="dialog"><button class="btn-main">Done</button></form>';
    const put = (s, t) => { box.querySelector(s).textContent = t; };
    put('.sent-text', 'Thank you, ' + values.name.trim() + '. Our team will read it and reply to you by email.');
    if (data.reference) { box.querySelector('.sent-ref').hidden = false; put('.sent-ref strong', data.reference); }
    put('.sent-mail', (data.confirming ? 'We are also sending a confirmation to ' : 'We will reply to ') + values.email.trim() + '. If you do not see our emails, look in your spam folder.');
    box.addEventListener('click', e => { if (e.target === box) box.close(); });
    box.addEventListener('close', () => { box.remove(); back.focus({ preventScroll: true }); });
    document.body.append(box); box.showModal();
  }
});

// SHA-256 of a short plain text. Returns its first 32 bits, which is all the sum above needs.
const sha256 = (() => {
  const K = [], H = [], w = new Int32Array(64), part = x => ((x - Math.floor(x)) * 4294967296) | 0;
  for (let p = 2; K.length < 64; p++) { let prime = true; for (let d = 2; d * d <= p; d++) if (p % d === 0) { prime = false; break; } if (prime) { if (H.length < 8) H.push(part(Math.sqrt(p))); K.push(part(Math.cbrt(p))); } }
  const r = (x, n) => (x >>> n) | (x << (32 - n));
  return text => {
    const size = ((text.length + 8) >> 6) + 1, data = new Int32Array(size * 16); let h = H.slice();
    for (let i = 0; i < text.length; i++) data[i >> 2] |= text.charCodeAt(i) << (24 - (i % 4) * 8);
    data[text.length >> 2] |= 128 << (24 - (text.length % 4) * 8); data[data.length - 1] = text.length * 8;
    for (let b = 0; b < data.length; b += 16) {
      let [a, c, d, e, f, g, i, j] = h;
      for (let t = 0; t < 64; t++) {
        if (t < 16) w[t] = data[b + t]; else { const x = w[t - 15], y = w[t - 2]; w[t] = (w[t - 16] + (r(x, 7) ^ r(x, 18) ^ (x >>> 3)) + w[t - 7] + (r(y, 17) ^ r(y, 19) ^ (y >>> 10))) | 0; }
        const one = (j + (r(f, 6) ^ r(f, 11) ^ r(f, 25)) + ((f & g) ^ (~f & i)) + K[t] + w[t]) | 0, two = ((r(a, 2) ^ r(a, 13) ^ r(a, 22)) + ((a & c) ^ (a & d) ^ (c & d))) | 0;
        j = i; i = g; g = f; f = (e + one) | 0; e = d; d = c; c = a; a = (one + two) | 0;
      }
      h = [a, c, d, e, f, g, i, j].map((v, k) => (v + h[k]) | 0);
    }
    return h[0];
  };
})();

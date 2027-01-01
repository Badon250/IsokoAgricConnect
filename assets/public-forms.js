// The contact form and the product enquiry form: sends them, then shows a popup that says it worked.
document.addEventListener('DOMContentLoaded', () => {
  document.querySelectorAll('#contact-form,form.isoko-enquiry').forEach(form => form.addEventListener('submit', async e => {
    e.preventDefault();
    const product = form.dataset.kind === 'Individual product enquiry', values = Object.fromEntries(new FormData(form).entries());
    const result = form.querySelector('.form-result'), button = form.querySelector('[type=submit]');
    if (button.disabled) return;
    button.disabled = true; result.textContent = 'Sending…';
    try {
      let response, data;
      try { response = await fetch('api/index.php?action=submit', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ ...values, kind: product ? 'product_enquiry' : 'message' }) }); data = await response.json(); }
      catch (x) { throw new Error('Your enquiry was not sent. Check your internet connection and try again, or call us.'); }
      if (!response.ok || !data.ok) throw new Error(data.error || 'Your enquiry was not sent. Please try again.');
      result.textContent = ''; form.reset(); sent(values, data, button);
    } catch (err) { result.textContent = err.message; } finally { button.disabled = false; }
  }));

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

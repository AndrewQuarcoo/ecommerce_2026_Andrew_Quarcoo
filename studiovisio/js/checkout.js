/* ============================================================
   checkout.js — start the order on the server, then open Paystack.

   1. POST the form to actions/checkout_start.php. The server checks it,
      writes a pending order with its own reference and returns the amount
      (computed from the database, not from this page).
   2. Open Paystack's popup with that reference; Mobile Money and card.
   3. On success go to the callback, which re-verifies with Paystack
      server-to-server before anything is marked paid.
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

const form = document.getElementById('checkout');
const payBtn = document.getElementById('pay');
const errorBox = document.getElementById('pay-error');
const cedi = n => 'GH₵ ' + (+n).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function syncFulfilment() {
    const choice = form.querySelector('input[name=fulfilment]:checked');
    const pickup = choice.value === 'pickup';
    form.querySelectorAll('[data-delivery]').forEach(el => (el.hidden = pickup));
    const total = document.getElementById('total');
    const amount = pickup ? total.dataset.pickup : total.dataset.delivery;
    total.textContent = cedi(amount);
    document.getElementById('fee').textContent = +choice.dataset.fee > 0 ? cedi(choice.dataset.fee) : 'Free';
    if (payBtn) payBtn.textContent = 'Pay ' + cedi(amount);
}
form.querySelectorAll('input[name=fulfilment]').forEach(r => r.addEventListener('change', syncFulfilment));
syncFulfilment();

function showErrors(errors) {
    form.querySelectorAll('.field-error[data-generated]').forEach(el => el.remove());
    form.querySelectorAll('.has-error').forEach(el => el.classList.remove('has-error'));
    Object.entries(errors || {}).forEach(([field, msg]) => {
        const box = form.querySelector(`[data-for="${field}"]`);
        if (!box) { errorBox.textContent = msg; return; }
        box.classList.add('has-error');
        const el = document.createElement('div');
        el.className = 'field-error';
        el.dataset.generated = '1';
        el.textContent = msg;
        box.appendChild(el);
    });
}

function busy(on, label) {
    payBtn.disabled = on;
    if (label) payBtn.textContent = label;
    if (!on) syncFulfilment();
}

form.addEventListener('submit', async e => {
    e.preventDefault();
    errorBox.textContent = '';
    if (!window.PaystackPop) {
        errorBox.textContent = 'Could not load Paystack. Check your connection and refresh the page.';
        return;
    }
    busy(true, 'Preparing your order…');
    let data;
    try {
        const res = await fetch(form.action, { method: 'POST', body: new FormData(form), credentials: 'same-origin' });
        data = await res.json();
    } catch {
        busy(false);
        errorBox.textContent = 'Could not reach the shop. Check your connection and try again.';
        return;
    }
    if (!data.ok) {
        busy(false);
        if (data.login) { window.location = data.login; return; }
        if (data.paid) { window.location = data.paid; return; }
        showErrors(data.errors || { cart: data.error });
        return;
    }
    showErrors({});
    busy(true, 'Waiting for payment…');
    // Paystack's v1 inline script calls `callback`/`onClose`; newer builds
    // call `onSuccess`/`onCancel`. Both are wired, and `settled` makes sure
    // only the first one to fire acts.
    let settled = false;
    const paid = () => { if (settled) return; settled = true; window.location = data.callback; };
    // Closing the popup is not proof nobody paid: a Mobile Money approval
    // can arrive late. The next Pay press checks with Paystack first
    // (checkout_start.php), so nobody is charged twice.
    const closed = () => {
        if (settled) return;
        busy(false);
        errorBox.textContent = 'Payment window closed. If you approved a Mobile Money prompt, press Pay again and we will find your payment.';
    };
    PaystackPop.setup({
        key: form.dataset.key,
        email: data.email,
        amount: data.amount,
        currency: data.currency,
        ref: data.reference,
        channels: ['mobile_money', 'card'],
        callback: paid,
        onSuccess: paid,
        onClose: closed,
        onCancel: closed,
    }).openIframe();
});

/* ============================================================
   app.js — small enhancements used on every page. Everything works
   without it; it only adds the mobile menu, quantity steppers and
   confirm-before-delete.
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

// Mobile menu
const toggle = document.querySelector('.nav-toggle');
const nav = document.getElementById('site-nav');
if (toggle && nav) {
    toggle.addEventListener('click', () => {
        const open = nav.classList.toggle('open');
        toggle.setAttribute('aria-expanded', String(open));
    });
}

// − / + buttons around a quantity input. A stepper inside a form with
// data-autosubmit submits it after a change (the cart page).
document.querySelectorAll('.qty').forEach(box => {
    const input = box.querySelector('input');
    box.querySelectorAll('button[data-step]').forEach(b => b.addEventListener('click', () => {
        const min = +(input.min || 1), max = +(input.max || 999);
        input.value = Math.min(max, Math.max(min, (+input.value || min) + +b.dataset.step));
        input.dispatchEvent(new Event('change', { bubbles: true }));
    }));
    if (box.closest('form[data-autosubmit]')) {
        input.addEventListener('change', () => box.closest('form').requestSubmit());
    }
});

// Buttons that delete something ask first (no browser dialog: the
// button turns into "Click again to confirm").
document.querySelectorAll('[data-confirm]').forEach(btn => {
    btn.addEventListener('click', e => {
        if (btn.dataset.armed) return;
        e.preventDefault();
        btn.dataset.armed = '1';
        const label = btn.textContent;
        btn.textContent = btn.dataset.confirm;
        setTimeout(() => { delete btn.dataset.armed; btn.textContent = label; }, 4000);
    });
});

// Close the header pop-overs when clicking elsewhere; opening one closes
// the other, and the search box gets focus.
document.addEventListener('click', e => {
    document.querySelectorAll('details.account-menu[open], details.search-menu[open]').forEach(d => { if (!d.contains(e.target)) d.open = false; });
});
document.querySelectorAll('details.search-menu, details.account-menu').forEach(d => d.addEventListener('toggle', () => {
    if (!d.open) return;
    document.querySelectorAll('details.search-menu, details.account-menu').forEach(o => { if (o !== d) o.open = false; });
    d.querySelector('input[type=search]')?.focus();
}));

// Before/after slider on the home page.
const ba = document.querySelector('[data-before-after]');
if (ba) {
    const range = ba.querySelector('input[type=range]');
    const after = ba.querySelector('.after'), line = ba.querySelector('.divider');
    const set = v => { after.style.clipPath = `inset(0 0 0 ${v}%)`; line.style.left = v + '%'; };
    range.addEventListener('input', () => set(range.value));
    set(range.value);
}

// Print buttons (inline onclick handlers are blocked by the CSP).
document.querySelectorAll('[data-print]').forEach(b => b.addEventListener('click', () => window.print()));

// A sort menu submits itself when changed.
document.querySelectorAll('select[data-autosubmit-select]').forEach(s => s.addEventListener('change', () => s.form.submit()));

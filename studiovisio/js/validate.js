/* ============================================================
   validate.js — the browser half of input validation.

   Mirrors core/validate.php rule for rule, so people see a problem as
   they type instead of after a round trip. The server checks everything
   again: this file is a convenience, never the protection.
   tests/validation_cases.json is run against both (tests/unit.php and
   tests/validate.test.mjs) so the two cannot drift apart.

   Use: <form data-validate> with fields marked data-rule="person_name"
   (or "?place" for optional). data-match="password" checks a repeat.
   Fields inside a [hidden] block (e.g. delivery fields when collecting)
   are skipped. The check runs on leaving a field and on submit, before
   any other submit handler (checkout.js included).
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

const INVISIBLE = /[­᠎​-‏⁠-⁤﻿]/gu;
const REQUIRED_MSG = 'This field is required.';
const BAD_CHARS_MSG = 'That contains characters we cannot accept.';

export const RULES = {
    person_name: { min: 2, max: 100, letters: 2, pattern: /^\p{L}[\p{L}\p{M}'’ .-]*$/u, end: /[\p{L}\p{M}.]$/u,
        msg: 'Enter your name using letters (spaces, hyphens and apostrophes are fine).' },
    place: { min: 2, max: 60, letters: 2, pattern: /^[\p{L}\p{M}\p{N} '’.,()/&#-]+$/u,
        msg: 'Enter a town or area using letters and numbers.' },
    address: { min: 5, max: 255, letters: 1, alnum: 3, pattern: /^[\p{L}\p{M}\p{N} '’.,()/&#:;+-]+$/u,
        msg: 'Enter an address or landmark (letters and numbers, at least 5 characters).' },
    company: { min: 2, max: 100, alnum: 2, pattern: /^[\p{L}\p{M}\p{N} '’.,()/&@+#!-]+$/u,
        msg: 'Enter a company name using letters and numbers.' },
    label: { min: 1, max: 60, alnum: 1, pattern: /^[\p{L}\p{M}\p{N} '’".,()/&+#%:×-]+$/u,
        msg: 'Use letters and numbers (60 characters at most).' },
    product_name: { min: 2, max: 100, alnum: 2, pattern: /^[\p{L}\p{M}\p{N} '’".,()/&+#%:×-]+$/u,
        msg: 'Enter a product name using letters and numbers (100 characters at most).' },
    note: { min: 0, max: 500, multiline: true, msg: 'Keep this to 500 characters.' },
    description: { min: 0, max: 255, multiline: true, msg: 'Keep the description to 255 characters.' },
    long_description: { min: 0, max: 1000, multiline: true, msg: 'Keep the description to 1,000 characters.' },
    request_text: { min: 10, max: 1000, letters: 5, multiline: true,
        msg: 'Describe the colour in a sentence or two (10 to 1,000 characters).' },
    hours: { min: 0, max: 100, msg: 'Keep opening hours to 100 characters.' },
};

const len = s => [...s].length;                       // code points, like mb_strlen
const count = (s, re) => (s.match(re) || []).length;

/** Same cleaning as clean_text() in PHP; null when the value cannot be accepted. */
export function cleanText(v, multiline = false) {
    if (typeof v !== 'string') return null;
    if (/[\uD800-\uDBFF](?![\uDC00-\uDFFF])|(?<![\uD800-\uDBFF])[\uDC00-\uDFFF]/.test(v)) return null;
    v = v.normalize('NFC').replace(INVISIBLE, '').replace(/\r\n?/g, '\n');
    if (!multiline) v = v.replace(/\n/g, ' ');
    v = v.replace(/[\t\p{Zs}]/gu, ' ');
    if (multiline ? /[^\P{C}\n]/u.test(v) : /\p{C}/u.test(v)) return null;
    if (multiline) {
        v = v.split('\n').map(l => l.replace(/ {2,}/g, ' ').trim()).join('\n').replace(/\n{3,}/g, '\n\n').trim();
    } else {
        v = v.replace(/ {2,}/g, ' ').trim();
    }
    return v;
}

const EMAIL = /^[a-z0-9._%+'-]+@[a-z0-9-]+(\.[a-z0-9-]+)*\.[a-z]{2,}$/;

function checkSpecial(rule, value, required) {
    if (rule === 'password') {
        if (typeof value !== 'string' || /\p{Cc}/u.test(value)) return { ok: false, value: '', error: BAD_CHARS_MSG };
        if (value === '' && required) return { ok: false, value: '', error: REQUIRED_MSG };
        if (new TextEncoder().encode(value).length > 72) return { ok: false, value: '', error: 'Use 72 characters or fewer.' };
        if (len(value) < 8 || !/\p{L}/u.test(value) || !/\p{N}/u.test(value)) {
            return { ok: false, value: '', error: 'Use at least 8 characters with a letter and a number.' };
        }
        return { ok: true, value, error: null };
    }
    let clean = cleanText(value);
    if (clean === null) return { ok: false, value: '', error: BAD_CHARS_MSG };
    if (clean === '') return required ? { ok: false, value: '', error: REQUIRED_MSG } : { ok: true, value: '', error: null };
    if (rule === 'email') {
        clean = clean.toLowerCase();
        const [local = '', domain = ''] = clean.split('@');
        const ok = clean.length <= 100 && EMAIL.test(clean) && !/^\.|\.$|\.\./.test(local)
            && domain.split('.').every(l => l && !l.startsWith('-') && !l.endsWith('-'));
        return ok ? { ok, value: clean, error: null } : { ok, value: clean, error: 'Enter a valid email address.' };
    }
    const digits = clean.replace(/[ ()-]/g, '');
    const ok = /^(\+233|0)[2-5]\d{8}$/.test(digits);
    return ok ? { ok, value: digits, error: null }
              : { ok, value: clean, error: 'Enter a Ghana phone number, e.g. 024 123 4567.' };
}

/** Same contract as check_field() in PHP. */
export function checkField(rule, value, required = true) {
    if (rule === 'present') {
        const ok = typeof value === 'string' && value !== '';
        return { ok, value, error: ok ? null : REQUIRED_MSG };
    }
    if (rule === 'email' || rule === 'phone' || rule === 'password') return checkSpecial(rule, value, required);
    const r = RULES[rule];
    const clean = cleanText(value, !!r.multiline);
    if (clean === null) return { ok: false, value: '', error: BAD_CHARS_MSG };
    if (clean === '') {
        return required && r.min > 0 ? { ok: false, value: '', error: REQUIRED_MSG } : { ok: true, value: '', error: null };
    }
    const n = len(clean);
    const bad = n < r.min || n > r.max
        || (r.pattern && !r.pattern.test(clean))
        || (r.end && !r.end.test(clean))
        || (r.letters && count(clean, /\p{L}/gu) < r.letters)
        || (r.alnum && count(clean, /[\p{L}\p{N}]/gu) < r.alnum);
    return bad ? { ok: false, value: clean, error: r.msg } : { ok: true, value: clean, error: null };
}

// ── wiring to forms (browser only) ─────────────────────────────
function box(el) {
    return el.closest('[data-for]') || el.closest('.field') || el.parentElement;
}

function showError(el, msg) {
    const b = box(el);
    b.querySelectorAll('.field-error[data-client]').forEach(x => x.remove());
    b.classList.toggle('has-error', !!msg);
    el.setAttribute('aria-invalid', msg ? 'true' : 'false');
    if (msg) {
        const d = document.createElement('div');
        d.className = 'field-error';
        d.dataset.client = '1';
        d.setAttribute('role', 'alert');
        d.textContent = msg;
        b.appendChild(d);
    }
}

function checkInput(el, form) {
    if (el.closest('[hidden]') || el.disabled) {
        showError(el, null);
        return true;
    }
    const spec = el.dataset.rule;
    const optional = spec.startsWith('?');
    const rule = spec.replace(/^\?/, '');
    const r = checkField(rule, el.value, !optional);
    let msg = r.error;
    if (!msg && el.dataset.match) {
        const other = form.querySelector(`[name="${el.dataset.match}"]`);
        if (other && other.value !== el.value) msg = 'The passwords do not match.';
    }
    // Show people the tidy version they are sending (not for passwords).
    if (r.ok && rule !== 'password' && el.value !== r.value && rule !== 'phone') el.value = r.value;
    showError(el, msg);
    return !msg;
}

export function attachValidation(root = document) {
    root.addEventListener('submit', e => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || !form.hasAttribute('data-validate')) return;
        // form.elements includes inputs placed outside the form with form="id".
        const fields = [...form.elements].filter(el => el.dataset && el.dataset.rule);
        const bad = fields.filter(el => !checkInput(el, form));
        if (bad.length) {
            e.preventDefault();
            e.stopImmediatePropagation();
            bad[0].focus();
        }
    }, true);
    root.addEventListener('focusout', e => {
        const el = e.target;
        if (el.dataset && el.dataset.rule && el.form && el.form.hasAttribute('data-validate') && el.value !== '') {
            checkInput(el, el.form);
        }
    });
    root.addEventListener('input', e => {
        const el = e.target;
        if (el.dataset && el.dataset.rule && el.getAttribute('aria-invalid') === 'true') showError(el, null);
    });
}

if (typeof document !== 'undefined') attachValidation();

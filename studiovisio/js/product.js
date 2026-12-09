/* ============================================================
   product.js — the product page: gallery thumbnails, colour swatches
   and the live price. The form works without this file (a plain <select>
   of colours); the server recomputes the price when the item is added.
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */

// Gallery: each thumbnail shows its view on the stage.
document.querySelectorAll('.thumbs button').forEach(b => b.addEventListener('click', () => {
    document.querySelectorAll('.thumbs button').forEach(x => x.setAttribute('aria-pressed', String(x === b)));
    document.querySelectorAll('[data-stage]').forEach(el => (el.hidden = el.dataset.stage !== b.dataset.view));
}));

const form = document.getElementById('buy');
if (form) {
    const select = document.getElementById('colour_code');
    const picker = document.getElementById('picker');
    const custom = document.getElementById('custom_hex');
    const customRow = document.getElementById('custom-row');
    const preview = document.getElementById('tint-preview');
    const total = document.getElementById('total');
    const unitEl = document.getElementById('unit-price');
    const cedi = n => 'GH₵ ' + n.toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    if (select && picker) {
        picker.hidden = false;
        select.querySelectorAll('option[data-hex]').forEach(opt => {
            const b = document.createElement('button');
            b.type = 'button';
            b.style.background = opt.dataset.hex;
            b.title = opt.textContent;
            b.setAttribute('aria-label', opt.textContent);
            b.dataset.code = opt.value;
            b.addEventListener('click', () => { select.value = opt.value; syncColour(); });
            picker.appendChild(b);
        });
        select.addEventListener('change', syncColour);
        custom.addEventListener('input', () => { select.value = ''; syncColour(); });
        syncColour();
    }

    // Show the chosen colour everywhere it appears: the label, the colour
    // thumbnail and the colour view on the stage.
    function syncColour() {
        const opt = select.selectedOptions[0];
        const isCustom = !select.value;
        const hex = isCustom ? custom.value : opt.dataset.hex;
        const code = isCustom ? 'Custom match' : opt.value;
        const name = isCustom ? custom.value.toUpperCase() : opt.dataset.name;
        customRow.style.opacity = isCustom ? '1' : '.55';
        picker.querySelectorAll('button').forEach(b => b.setAttribute('aria-pressed', String(b.dataset.code === select.value)));
        preview.querySelector('i').style.background = hex;
        preview.querySelector('span').textContent = name + ' · ' + code;
        document.querySelectorAll('[data-thumb-colour], [data-stage="colour"]').forEach(el => (el.style.background = hex));
        document.querySelectorAll('[data-colour-code]').forEach(el => (el.textContent = code));
        document.querySelectorAll('[data-colour-name]').forEach(el => (el.textContent = ' ' + name));
    }

    // Price: tin price × finish multiplier, × quantity for the total.
    function syncPrice() {
        const finish = form.querySelector('input[name=finish_id]:checked');
        const size = form.querySelector('input[name=size_id]:checked');
        const mult = finish ? +finish.dataset.mult : 1;
        form.querySelectorAll('input[name=size_id]').forEach(r => {
            r.closest('label').querySelector('[data-size-price]').textContent = cedi(Math.round(+r.dataset.price * mult * 100) / 100);
        });
        const unit = size ? Math.round(+size.dataset.price * mult * 100) / 100 : +total.dataset.unit;
        const qty = Math.max(1, Math.min(999, parseInt(form.qty.value, 10) || 1));
        unitEl.textContent = cedi(unit);
        total.textContent = cedi(unit * qty);
    }
    form.addEventListener('change', syncPrice);
    form.addEventListener('input', syncPrice);
    syncPrice();
}

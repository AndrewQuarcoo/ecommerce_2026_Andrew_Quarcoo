/* ============================================================
   pricing.js — shared by the visualiser and the calculator.

   Reads the catalogue the page embedded (#sv-data: colours, paints with
   their tin prices, finishes, tester) and prices a number of litres with
   the visualiser engine's tinsFor (cheapest mix of tins). The server runs
   the same algorithm (core/pricing.php) when the plan is added to the
   cart, so what is shown here is what is charged.
   ============================================================
   AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
   */
import { tinsFor } from './visualiser/engine.js';

export const DATA = JSON.parse(document.getElementById('sv-data').textContent);
export const paintById = id => DATA.paints.find(p => p.id === +id);
export const finishByName = name => DATA.finishes.find(f => f.name === name);
export const colourByCode = code => DATA.colours.find(c => c.code === code);

export const cedi = n => 'GH₵ ' + (+n).toLocaleString('en-GH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
const round2 = n => Math.round(n * 100) / 100;

/** Paintable m²: width × height less doors and windows (never negative). */
export const wallArea = (w, h, doors = 0, windows = 0) =>
    Math.max(0, w * h - doors * DATA.doorM2 - windows * DATA.windowM2);

/** The cheapest tins for `litres` of a paint in a finish. */
export function tinPlan(paint, finishName, litres) {
    const mult = paint.tintable ? (finishByName(finishName)?.multiplier ?? 1) : 1;
    const tins = paint.sizes.map(s => ({ l: Math.round(s.litres), p: round2(s.price * mult), label: s.label }));
    const best = tinsFor(litres, '', tins);
    const lines = tins.filter(t => best.tins[t.l + ' L']).map(t => ({ label: t.label, qty: best.tins[t.l + ' L'], price: t.p }));
    return { lines, cost: round2(best.cost), litres: best.litres };
}

export const describeTins = plan => plan.lines.map(t => `${t.qty} × ${t.label}`).join(' + ') || '–';

/** Send a plan to the cart. @returns {Promise<{ok, error?, count?, cart?}>} */
export async function addPlanToCart(items, testers) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    try {
        const res = await fetch(new URL('../actions/cart_add_plan.php', import.meta.url), {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': token },
            body: JSON.stringify({ items, testers }),
        });
        const data = await res.json();
        if (data.ok) document.querySelectorAll('[data-cart-count]').forEach(b => (b.textContent = data.count));
        return data;
    } catch {
        return { ok: false, error: 'Could not reach the shop. Check your connection and try again.' };
    }
}

/* admin.js — show only the product fields that apply to the chosen type.
 * AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
*/
const kind = document.getElementById('kind');
if (kind) {
    const sync = () => document.querySelectorAll('[data-kind]').forEach(el => {
        el.hidden = !el.dataset.kind.split(' ').includes(kind.value);
    });
    kind.addEventListener('change', sync);
    sync();
}

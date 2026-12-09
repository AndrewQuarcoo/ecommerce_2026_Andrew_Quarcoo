// validate.test.mjs — js/validate.js must agree with core/validate.php.
//   node --test tests/validate.test.mjs
// Runs the same cases as tests/unit.php (tests/validation_cases.json).
// AI use: written with AI assistance (Claude, Anthropic); see AI_DECLARATION.md.
import { test } from 'node:test';
import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { checkField, cleanText } from '../js/validate.js';

const { cases } = JSON.parse(readFileSync(new URL('./validation_cases.json', import.meta.url), 'utf8'));

for (const c of cases) {
    test(`${c.rule} ${JSON.stringify(c.input).slice(0, 60)} → ${c.ok ? 'accepted' : 'refused'}`, () => {
        const r = checkField(c.rule, c.input, c.required ?? true);
        assert.equal(r.ok, c.ok, r.error || 'accepted');
        if ('value' in c) assert.equal(r.value, c.value);
    });
}

test('non-strings are refused', () => {
    assert.equal(cleanText(['a']), null);
    assert.equal(checkField('person_name', ['Ama']).ok, false);
});

test('a lone surrogate (broken text) is refused', () => {
    assert.equal(cleanText('Ama\uD800'), null);
});

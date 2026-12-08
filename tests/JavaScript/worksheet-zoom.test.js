import assert from 'node:assert/strict';
import test from 'node:test';
import { initWorksheetZoom } from '../../resources/js/worksheet-zoom.js';

test('worksheet zoom starts at 100%, clamps limits, updates percentage and resets', () => {
    const button = () => {
        const events = {};
        const attributes = {};
        const classes = new Set();
        return {
            attributes, classes,
            addEventListener: (type, listener) => { events[type] = listener; },
            setAttribute: (key, value) => { attributes[key] = value; },
            classList: { toggle: (name, enabled) => enabled ? classes.add(name) : classes.delete(name) },
            click: () => events.click(),
        };
    };
    const out = button();
    const input = button();
    const reset = button();
    const value = { textContent: '' };
    const table = { style: {} };
    const toolbar = {
        hidden: true,
        querySelector: (selector) => ({ '[data-zoom-out]': out, '[data-zoom-in]': input, '[data-zoom-reset]': reset, '[data-zoom-value]': value })[selector],
    };
    initWorksheetZoom({ querySelector: (selector) => selector === '.chr-worksheet' ? table : toolbar });
    assert.equal(toolbar.hidden, false);
    assert.equal(value.textContent, '100%');
    assert.equal(table.style.zoom, '1');
    out.click();
    assert.equal(value.textContent, '90%');
    assert.equal(table.style.zoom, '0.9');
    assert.equal(out.attributes['aria-disabled'], 'false');
    out.click();
    assert.equal(value.textContent, '75%');
    assert.equal(table.style.zoom, '0.75');
    assert.equal(out.attributes['aria-disabled'], 'false');
    out.click(); out.click();
    assert.equal(value.textContent, '50%');
    assert.equal(table.style.zoom, '0.5');
    assert.equal(out.attributes['aria-disabled'], 'true');
    assert.equal(out.classes.has('disabled'), true);
    reset.click();
    assert.equal(value.textContent, '100%');
    assert.equal(table.style.zoom, '1');
    out.click(); out.click(); out.click();
    for (const level of [75, 90, 100, 110, 125]) {
        input.click();
        assert.equal(value.textContent, `${level}%`);
        assert.equal(table.style.zoom, String(level / 100));
    }
    input.click();
    assert.equal(value.textContent, '125%');
    assert.equal(input.attributes['aria-disabled'], 'true');
    reset.click();
    assert.equal(value.textContent, '100%');
    assert.equal(table.style.zoom, '1');
    assert.equal(out.attributes['aria-disabled'], 'false');
    assert.equal(input.attributes['aria-disabled'], 'false');
    assert.equal(out.classes.has('disabled'), false);
    assert.equal(input.classes.has('disabled'), false);
});

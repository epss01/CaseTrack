import assert from 'node:assert/strict';
import test from 'node:test';
import { evaluateFormSection } from '../../resources/js/form-progress.js';

test('section is complete only when required fields, radio groups, and minimum rows are satisfied', () => {
    assert.equal(evaluateFormSection({
        requiredValues: ['CASE-2026-001', 'Sample title'],
        radioGroups: [{ checked: true }],
        minRows: 0,
    }), true);

    assert.equal(evaluateFormSection({
        requiredValues: ['CASE-2026-001', '   '],
        radioGroups: [{ checked: true }],
    }), false);

    assert.equal(evaluateFormSection({
        requiredValues: ['CASE-2026-001'],
        radioGroups: [{ checked: false }],
    }), false);

    assert.equal(evaluateFormSection({
        requiredValues: [],
        minRows: 1,
        filledRowCount: 0,
    }), false);

    assert.equal(evaluateFormSection({
        requiredValues: [],
        minRows: 1,
        filledRowCount: 1,
    }), true);
});

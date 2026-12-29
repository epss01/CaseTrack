import assert from 'node:assert/strict';
import test from 'node:test';
import { formatComplexityReadout } from '../../resources/js/complexity-picker.js';

test('formats complexity readout for unselected, anchor, and intermediate weights', () => {
    assert.equal(formatComplexityReadout(null), 'Not selected');
    assert.equal(formatComplexityReadout(''), 'Not selected');
    assert.equal(formatComplexityReadout(0), 'Not selected');
    assert.equal(formatComplexityReadout(1), '1 of 5 · Straightforward');
    assert.equal(formatComplexityReadout(2), '2 of 5');
    assert.equal(formatComplexityReadout(3), '3 of 5 · Moderate');
    assert.equal(formatComplexityReadout(4), '4 of 5');
    assert.equal(formatComplexityReadout(5), '5 of 5 · Highly complex');
    assert.equal(formatComplexityReadout(6), 'Not selected');
});

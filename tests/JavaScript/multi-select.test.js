import assert from 'node:assert/strict';
import test from 'node:test';
import { summarizeMultiSelect } from '../../resources/js/multi-select.js';

test('summarizes multi-select labels for empty, single, and stacked selections', () => {
    assert.equal(summarizeMultiSelect([], 'All statuses'), 'All statuses');
    assert.equal(summarizeMultiSelect(['Docketed'], 'All statuses'), 'Docketed');
    assert.equal(summarizeMultiSelect(['Docketed', 'For review', 'Closed'], 'All statuses'), '3 selected');
});

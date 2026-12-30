import assert from 'node:assert/strict';
import test from 'node:test';
import { evaluatePasswordRequirements } from '../../resources/js/password-controls.js';

test('evaluates each password requirement live as the user types', () => {
    const empty = evaluatePasswordRequirements('', '');
    assert.equal(empty.metCount, 0);
    assert.equal(empty.allMet, false);

    const partial = evaluatePasswordRequirements('case2026', 'case2026');
    assert.equal(partial.checks.length, true);
    assert.equal(partial.checks.case, false);
    assert.equal(partial.checks.number, true);
    assert.equal(partial.checks.symbol, false);
    assert.equal(partial.checks.match, true);
    assert.equal(partial.metCount, 3);
    assert.equal(partial.allMet, false);

    const tooLong = evaluatePasswordRequirements(`${'Aa1!'.repeat(18)}x`, `${'Aa1!'.repeat(18)}x`);
    assert.equal(tooLong.checks.length, false);
    assert.equal(tooLong.allMet, false);

    // 40 UTF-8 characters (78 bytes) exceeds bcrypt's 72-byte ceiling.
    const tooManyBytes = `${'Ññ'.repeat(19)}1!`;
    const unicodeOverBytes = evaluatePasswordRequirements(tooManyBytes, tooManyBytes);
    assert.equal(unicodeOverBytes.checks.length, false);
    assert.equal(unicodeOverBytes.allMet, false);

    const mismatch = evaluatePasswordRequirements('CaseTrack#2026', 'CaseTrack#202');
    assert.equal(mismatch.checks.case, true);
    assert.equal(mismatch.checks.symbol, true);
    assert.equal(mismatch.checks.match, false);
    assert.equal(mismatch.allMet, false);

    const complete = evaluatePasswordRequirements('CaseTrack#2026', 'CaseTrack#2026');
    assert.equal(complete.metCount, 5);
    assert.equal(complete.allMet, true);

    const unicode = evaluatePasswordRequirements('Ñandú#2026', 'Ñandú#2026');
    assert.equal(unicode.allMet, true);
});

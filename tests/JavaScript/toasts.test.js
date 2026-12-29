import assert from 'node:assert/strict';
import test from 'node:test';
import { computeToastDuration, createToastManager } from '../../resources/js/toasts.js';

function createClock() {
    let time = 1000;
    let nextTimerId = 1;
    const timers = new Map();

    return {
        now: () => time,
        setTimer: (fn, ms) => {
            const id = nextTimerId++;
            timers.set(id, { fn, runAt: time + ms });
            return id;
        },
        clearTimer: (id) => {
            timers.delete(id);
        },
        advance: (ms) => {
            const target = time + ms;
            while (true) {
                let earliestId = null;
                let earliest = null;
                for (const [id, timer] of timers.entries()) {
                    if (timer.runAt <= target && (earliest === null || timer.runAt < earliest.runAt)) {
                        earliest = timer;
                        earliestId = id;
                    }
                }
                if (!earliest) {
                    break;
                }
                timers.delete(earliestId);
                time = earliest.runAt;
                earliest.fn();
            }
            time = target;
        },
    };
}

test('longer text gets longer duration and errors never auto-dismiss', () => {
    const shortMs = computeToastDuration('Saved.', 'success');
    const mediumMs = computeToastDuration('Case docket DEMO-VIII-2026-001 was updated and reassigned.', 'success');
    const longMs = computeToastDuration('A'.repeat(300), 'info');

    assert.equal(shortMs, 4300);
    assert.ok(mediumMs > shortMs);
    assert.equal(longMs, 12000);
    assert.equal(computeToastDuration('Server rejected this change.', 'error'), null);
});

test('hover or focus pauses timers and resumes with exact remaining time', () => {
    const clock = createClock();
    const manager = createToastManager({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
    });

    manager.show({ type: 'success', message: 'Saved.' }); // 4300ms
    clock.advance(2000);
    assert.equal(manager.getItems().length, 1);

    manager.pauseAll();
    clock.advance(10000);
    assert.equal(manager.getItems().length, 1, 'Toast must stay while paused');

    manager.resumeAll();
    clock.advance(2200);
    assert.equal(manager.getItems().length, 1, 'Toast should still have ~100ms remaining');
    clock.advance(200);
    assert.equal(manager.getItems().length, 0, 'Toast should dismiss after remaining time elapses');
});

test('five toasts stack and fan out when paused/hovered', () => {
    const clock = createClock();
    let latestState = null;
    const manager = createToastManager({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
        onChange: (state) => { latestState = state; },
    });

    for (let i = 1; i <= 5; i++) {
        manager.show({ type: 'info', message: `Message ${i}` });
    }

    assert.equal(latestState.items.length, 5);
    assert.equal(latestState.stacked, true);
    assert.equal(latestState.items[0].message, 'Message 5');

    manager.pauseAll();
    assert.equal(latestState.stacked, false, 'Hover/focus fans out the stack');
    assert.equal(latestState.paused, true);
});

test('same toast three times renders once with count 3 and resets timer', () => {
    const clock = createClock();
    const manager = createToastManager({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
    });

    manager.show({ type: 'success', message: 'Saved changes.' });
    clock.advance(3000);
    manager.show({ type: 'success', message: 'Saved changes.' });
    manager.show({ type: 'success', message: 'Saved changes.' });

    const items = manager.getItems();
    assert.equal(items.length, 1);
    assert.equal(items[0].count, 3);

    clock.advance(3500);
    assert.equal(manager.getItems().length, 1, 'Timer should have reset on duplicate');
    clock.advance(2000);
    assert.equal(manager.getItems().length, 0);
});

test('error toasts stay until the user explicitly dismisses them', () => {
    const clock = createClock();
    const manager = createToastManager({
        now: clock.now,
        setTimer: clock.setTimer,
        clearTimer: clock.clearTimer,
    });

    const entry = manager.show({ type: 'error', message: 'Could not save record.' });
    clock.advance(60000);
    assert.equal(manager.getItems().length, 1, 'Error toast must persist indefinitely');

    manager.dismiss(entry.id);
    assert.equal(manager.getItems().length, 0);
});

const BASE_DURATION_MS = 4000;
const MS_PER_CHAR = 50;
const MIN_DURATION_MS = 4000;
const MAX_DURATION_MS = 12000;
const MAX_VISIBLE_STACK = 5;

const ICON_PATHS = {
    success: '<path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><polyline points="22 4 12 14.01 9 11.01"/>',
    info: '<circle cx="12" cy="12" r="9"/><line x1="12" y1="11" x2="12" y2="17"/><line x1="12" y1="7" x2="12.01" y2="7"/>',
    warning: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
    error: '<path d="M10.29 3.86 1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"/><line x1="12" y1="9" x2="12" y2="13"/><line x1="12" y1="17" x2="12.01" y2="17"/>',
};

export function normalizeToastType(type) {
    if (type === 'error' || type === 'danger') {
        return 'error';
    }
    if (type === 'warning' || type === 'info' || type === 'success') {
        return type;
    }
    return 'success';
}

export function computeToastDuration(message, type = 'success') {
    const normalized = normalizeToastType(type);
    if (normalized === 'error') {
        return null;
    }
    const text = String(message ?? '').trim();
    const raw = BASE_DURATION_MS + Math.round(text.length * MS_PER_CHAR);
    return Math.min(MAX_DURATION_MS, Math.max(MIN_DURATION_MS, raw));
}

export function toastKey(type, message) {
    return `${normalizeToastType(type)}::${String(message ?? '').trim()}`;
}

export function createToastManager({
    now = () => Date.now(),
    setTimer = (fn, ms) => setTimeout(fn, ms),
    clearTimer = (id) => clearTimeout(id),
    onChange = () => {},
} = {}) {
    let nextId = 1;
    let paused = false;
    const items = [];

    const clearEntryTimer = (entry) => {
        if (entry.timerId !== null) {
            clearTimer(entry.timerId);
            entry.timerId = null;
        }
    };

    const scheduleEntry = (entry) => {
        clearEntryTimer(entry);
        if (entry.durationMs === null || paused || entry.remainingMs <= 0) {
            return;
        }
        entry.startedAt = now();
        entry.timerId = setTimer(() => {
            entry.timerId = null;
            entry.remainingMs = 0;
            dismiss(entry.id);
        }, entry.remainingMs);
    };

    const emit = (event = 'update', target = null) => {
        onChange({
            event,
            target,
            paused,
            stacked: items.length > 1 && !paused,
            items: items.map((entry, index) => ({
                ...entry,
                stackIndex: index,
                hiddenInStack: !paused && index >= MAX_VISIBLE_STACK,
            })),
        });
    };

    const show = ({ type = 'success', message = '' } = {}) => {
        const cleanMessage = String(message ?? '').trim();
        if (!cleanMessage) {
            return null;
        }
        const normalizedType = normalizeToastType(type);
        const key = toastKey(normalizedType, cleanMessage);
        const existingIndex = items.findIndex((entry) => entry.key === key);

        if (existingIndex !== -1) {
            const [existing] = items.splice(existingIndex, 1);
            existing.count += 1;
            existing.durationMs = computeToastDuration(cleanMessage, normalizedType);
            existing.remainingMs = existing.durationMs;
            existing.startedAt = null;
            items.unshift(existing);
            scheduleEntry(existing);
            emit('dedupe', existing);
            return existing;
        }

        const durationMs = computeToastDuration(cleanMessage, normalizedType);
        const entry = {
            id: nextId++,
            key,
            type: normalizedType,
            message: cleanMessage,
            count: 1,
            durationMs,
            remainingMs: durationMs,
            startedAt: null,
            timerId: null,
        };
        items.unshift(entry);
        scheduleEntry(entry);
        emit('add', entry);
        return entry;
    };

    const dismiss = (id) => {
        const index = items.findIndex((entry) => entry.id === id);
        if (index === -1) {
            return false;
        }
        const [removed] = items.splice(index, 1);
        clearEntryTimer(removed);
        emit('dismiss', removed);
        return true;
    };

    const pauseAll = () => {
        if (paused) {
            return;
        }
        paused = true;
        const current = now();
        for (const entry of items) {
            if (entry.durationMs === null) {
                continue;
            }
            if (entry.startedAt !== null) {
                const elapsed = Math.max(0, current - entry.startedAt);
                entry.remainingMs = Math.max(100, entry.remainingMs - elapsed);
                entry.startedAt = null;
            }
            clearEntryTimer(entry);
        }
        emit('pause');
    };

    const resumeAll = () => {
        if (!paused) {
            return;
        }
        paused = false;
        for (const entry of items) {
            scheduleEntry(entry);
        }
        emit('resume');
    };

    const dismissFront = () => {
        if (items.length === 0) {
            return false;
        }
        return dismiss(items[0].id);
    };

    return {
        show,
        dismiss,
        dismissFront,
        pauseAll,
        resumeAll,
        isPaused: () => paused,
        getItems: () => items.slice(),
    };
}

function buildSvg(paths, size = 18) {
    const svg = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    svg.setAttribute('class', 'ct-icon');
    svg.setAttribute('width', String(size));
    svg.setAttribute('height', String(size));
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '1.8');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.innerHTML = paths;
    return svg;
}

function createToastElement(entry, onDismiss) {
    const isError = entry.type === 'error';
    const el = document.createElement('div');
    el.className = `ct-toast ct-toast--${entry.type}`;
    el.dataset.ctToast = '';
    el.dataset.toastId = String(entry.id);
    el.dataset.toastType = entry.type;
    el.dataset.toastMessage = entry.message;
    el.setAttribute('role', isError ? 'alert' : 'status');
    el.setAttribute('aria-live', isError ? 'assertive' : 'polite');
    el.setAttribute('aria-atomic', 'true');

    const iconWrap = document.createElement('span');
    iconWrap.className = 'ct-toast__icon';
    iconWrap.setAttribute('aria-hidden', 'true');
    iconWrap.appendChild(buildSvg(ICON_PATHS[entry.type] || ICON_PATHS.success, 18));

    const body = document.createElement('div');
    body.className = 'ct-toast__body';

    const messageEl = document.createElement('span');
    messageEl.className = 'ct-toast__message';
    messageEl.dataset.toastMessageText = '';
    messageEl.textContent = entry.message;

    const countEl = document.createElement('span');
    countEl.className = 'ct-toast__count';
    countEl.dataset.toastCount = '';
    countEl.hidden = entry.count <= 1;

    body.append(messageEl, countEl);

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.className = 'ct-toast__close';
    closeBtn.dataset.toastClose = '';
    closeBtn.setAttribute('aria-label', 'Dismiss notification');
    closeBtn.appendChild(buildSvg('<line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/>', 16));
    closeBtn.addEventListener('click', () => onDismiss(entry.id));

    el.append(iconWrap, body, closeBtn);

    if (!isError) {
        const progress = document.createElement('span');
        progress.className = 'ct-toast__progress';
        progress.dataset.toastProgress = '';
        progress.setAttribute('aria-hidden', 'true');
        progress.style.animationDuration = `${entry.durationMs}ms`;
        el.appendChild(progress);
    }

    return el;
}

export function syncStickyBarToastOffset(doc = document) {
    const bar = doc.querySelector('.sticky-action-bar');
    if (!bar) {
        doc.documentElement.style.setProperty('--ct-sticky-bar-offset', '0px');
        return;
    }
    const height = Math.ceil(bar.getBoundingClientRect().height || 0);
    doc.documentElement.style.setProperty('--ct-sticky-bar-offset', `${height > 0 ? height + 8 : 80}px`);
}

export function initToasts(doc = document) {
    const stack = doc.querySelector('[data-ct-toast-stack]');
    if (!stack || stack.dataset.toastInitialized === 'true') {
        return window.CaseTrackToast || null;
    }
    stack.dataset.toastInitialized = 'true';

    const domById = new Map();
    let isHovered = false;
    let hasFocus = false;

    const initialFlashes = Array.from(stack.querySelectorAll('[data-ct-toast]')).map((node) => ({
        type: node.dataset.toastType || 'success',
        message: node.dataset.toastMessage || node.textContent.trim(),
    }));
    stack.replaceChildren();

    const manager = createToastManager({
        onChange: ({ event, target, paused, stacked, items }) => {
            stack.dataset.toastStacked = stacked ? 'true' : 'false';
            stack.classList.toggle('is-expanded', paused && items.length > 1);
            stack.classList.toggle('is-paused', paused);

            let dismissedHadFocus = false;
            const activeIds = new Set(items.map((item) => item.id));
            for (const [id, el] of domById.entries()) {
                if (!activeIds.has(id)) {
                    if (doc.activeElement && el.contains(doc.activeElement)) {
                        dismissedHadFocus = true;
                    }
                    el.remove();
                    domById.delete(id);
                }
            }

            items.forEach((entry, index) => {
                let el = domById.get(entry.id);
                const isNew = !el;
                if (isNew) {
                    el = createToastElement(entry, (id) => manager.dismiss(id));
                    domById.set(entry.id, el);
                }

                el.style.setProperty('--ct-toast-index', String(index));
                el.dataset.stackIndex = String(index);
                el.classList.toggle('is-stack-overflow', entry.hiddenInStack);

                const countEl = el.querySelector('[data-toast-count]');
                if (countEl) {
                    countEl.hidden = entry.count <= 1;
                    if (entry.count > 1) {
                        countEl.textContent = `×${entry.count}`;
                        countEl.setAttribute('aria-label', `Repeated ${entry.count} times`);
                    }
                }

                if (event === 'dedupe' && target && target.id === entry.id) {
                    if (countEl) {
                        countEl.classList.remove('is-pulsing');
                        void countEl.offsetWidth;
                        countEl.classList.add('is-pulsing');
                    }
                    const progress = el.querySelector('[data-toast-progress]');
                    if (progress && entry.durationMs !== null) {
                        progress.style.animation = 'none';
                        void progress.offsetWidth;
                        progress.style.animation = '';
                        progress.style.animationDuration = `${entry.durationMs}ms`;
                    }
                }

                // Only insert/move nodes when mounted state or visual order actually changed so
                // active focus inside a toast is never dropped by DOM re-insertion.
                const currentAtSlot = stack.children[index] || null;
                if (isNew || el.parentNode !== stack) {
                    stack.insertBefore(el, currentAtSlot);
                } else if (currentAtSlot !== el && (event === 'add' || event === 'dedupe')) {
                    stack.insertBefore(el, currentAtSlot);
                }
            });

            if (dismissedHadFocus) {
                const nextFocusBtn = stack.querySelector('[data-toast-close]');
                if (nextFocusBtn) {
                    nextFocusBtn.focus();
                    hasFocus = true;
                } else {
                    hasFocus = false;
                }
            } else if (event === 'dismiss') {
                hasFocus = Boolean(doc.activeElement && stack.contains(doc.activeElement));
            }

            if (event === 'dismiss' && !isHovered && !hasFocus && manager.isPaused()) {
                manager.resumeAll();
            }
        },
    });

    const syncPauseState = () => {
        if (isHovered || hasFocus) {
            manager.pauseAll();
        } else {
            manager.resumeAll();
        }
    };

    stack.addEventListener('mouseenter', () => {
        isHovered = true;
        syncPauseState();
    });
    stack.addEventListener('mouseleave', () => {
        isHovered = false;
        syncPauseState();
    });
    stack.addEventListener('focusin', () => {
        hasFocus = true;
        syncPauseState();
    });
    stack.addEventListener('focusout', (event) => {
        if (!stack.contains(event.relatedTarget)) {
            hasFocus = false;
            syncPauseState();
        }
    });
    stack.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            const focusedToast = event.target?.closest?.('[data-ct-toast]');
            if (focusedToast && focusedToast.dataset.toastId) {
                manager.dismiss(Number(focusedToast.dataset.toastId));
            } else {
                manager.dismissFront();
            }
        }
    });

    for (const flash of initialFlashes) {
        manager.show(flash);
    }

    syncStickyBarToastOffset(doc);
    window.addEventListener('resize', () => syncStickyBarToastOffset(doc), { passive: true });

    const api = {
        show: (options) => manager.show(options),
        success: (message) => manager.show({ type: 'success', message }),
        info: (message) => manager.show({ type: 'info', message }),
        warning: (message) => manager.show({ type: 'warning', message }),
        error: (message) => manager.show({ type: 'error', message }),
        dismiss: (id) => manager.dismiss(id),
    };

    window.CaseTrackToast = api;
    return api;
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initToasts(document));
    } else {
        initToasts(document);
    }
}

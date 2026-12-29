import { syncStickyBarToastOffset } from './toasts.js';

export function evaluateFormSection({ requiredValues = [], radioGroups = [], minRows = 0, filledRowCount = 0 } = {}) {
    const allFieldsFilled = requiredValues.every((value) => String(value ?? '').trim() !== '');
    const allRadiosChosen = radioGroups.every((group) => Boolean(group.checked));
    const hasEnoughRows = minRows <= 0 || filledRowCount >= minRows;
    return allFieldsFilled && allRadiosChosen && hasEnoughRows;
}

function inspectSectionElement(sectionEl) {
    const requiredInputs = Array.from(sectionEl.querySelectorAll('input[required], select[required], textarea[required]'));
    const requiredValues = [];
    const radioByName = new Map();

    for (const control of requiredInputs) {
        if (control.disabled) {
            continue;
        }
        if (control.type === 'radio') {
            const name = control.name || control.id;
            const prev = radioByName.get(name) || { checked: false };
            if (control.checked) {
                prev.checked = true;
            }
            radioByName.set(name, prev);
        } else if (control.type === 'checkbox') {
            requiredValues.push(control.checked ? '1' : '');
        } else {
            requiredValues.push(control.value);
        }
    }

    const minRows = Number(sectionEl.dataset.progressMinRows || 0);
    const requiredRowFields = (sectionEl.dataset.progressRequiredFields || 'name')
        .split(',')
        .map((field) => field.trim())
        .filter(Boolean);
    let filledRowCount = 0;

    if (minRows > 0) {
        const rows = Array.from(sectionEl.querySelectorAll('[data-party-row], .party-row'));
        filledRowCount = rows.filter((row) => {
            if (row.classList.contains('is-marked-removal') || row.classList.contains('is-removing')) {
                return false;
            }
            return requiredRowFields.every((fieldName) => {
                const input = row.querySelector(`input[name$="[${fieldName}]"]`);
                return Boolean(input && input.value.trim() !== '');
            });
        }).length;
    }

    return evaluateFormSection({
        requiredValues,
        radioGroups: Array.from(radioByName.values()),
        minRows,
        filledRowCount,
    });
}

export function initFormProgress(root = document) {
    root.querySelectorAll('form[data-form-progress]').forEach((form) => {
        if (form.dataset.formProgressBound === 'true') {
            return;
        }
        form.dataset.formProgressBound = 'true';

        const bar = form.querySelector('[data-form-progress-bar]')
            || root.querySelector(`[data-form-progress-for="${form.id}"]`);
        const sections = Array.from(form.querySelectorAll('[data-progress-section]'));
        if (!bar || sections.length === 0) {
            return;
        }

        const summaryEl = bar.querySelector('[data-progress-summary]');
        const fillEl = bar.querySelector('[data-progress-fill]');
        const stickyStatusEl = form.querySelector('[data-sticky-form-status]');

        const update = () => {
            let readyCount = 0;

            sections.forEach((section) => {
                const id = section.id;
                const complete = inspectSectionElement(section);
                if (complete) {
                    readyCount += 1;
                }
                const link = bar.querySelector(`[data-progress-link="${id}"]`);
                if (link) {
                    link.classList.toggle('is-complete', complete);
                    const stateText = link.querySelector('[data-progress-sr-state]');
                    if (stateText) {
                        stateText.textContent = complete ? ' (completed)' : '';
                    }
                }
            });

            const total = sections.length;
            const pct = total > 0 ? Math.round((readyCount / total) * 100) : 0;

            if (fillEl) {
                fillEl.style.width = `${pct}%`;
            }
            if (summaryEl) {
                summaryEl.textContent = `${readyCount} of ${total} sections ready`;
            }
            if (stickyStatusEl) {
                const remaining = total - readyCount;
                stickyStatusEl.textContent = remaining === 0
                    ? 'All sections ready'
                    : `${readyCount} of ${total} sections ready`;
                stickyStatusEl.dataset.ready = remaining === 0 ? 'true' : 'false';
            }
        };

        bar.querySelectorAll('[data-progress-link]').forEach((link) => {
            link.addEventListener('click', (event) => {
                const targetId = link.dataset.progressLink;
                const target = targetId ? form.querySelector(`#${CSS.escape(targetId)}`) : null;
                if (!target) {
                    return;
                }
                event.preventDefault();
                bar.querySelectorAll('[data-progress-link]').forEach((item) => {
                    const active = item === link;
                    item.classList.toggle('is-active', active);
                    if (active) {
                        item.setAttribute('aria-current', 'location');
                    } else {
                        item.removeAttribute('aria-current');
                    }
                });
                const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
                target.scrollIntoView({ behavior: reduced ? 'auto' : 'smooth', block: 'start' });
            });
        });

        if (typeof IntersectionObserver !== 'undefined') {
            const observer = new IntersectionObserver((entries) => {
                const visible = entries
                    .filter((entry) => entry.isIntersecting)
                    .sort((a, b) => a.boundingClientRect.top - b.boundingClientRect.top)[0];
                if (!visible) {
                    return;
                }
                bar.querySelectorAll('[data-progress-link]').forEach((link) => {
                    const active = link.dataset.progressLink === visible.target.id;
                    link.classList.toggle('is-active', active);
                    if (active) {
                        link.setAttribute('aria-current', 'location');
                    } else {
                        link.removeAttribute('aria-current');
                    }
                });
            }, { rootMargin: '-18% 0px -65% 0px', threshold: 0.05 });

            sections.forEach((section) => observer.observe(section));
        }

        form.addEventListener('input', update);
        form.addEventListener('change', update);
        form.addEventListener('ct:people-updated', update);

        update();
    });

    if (typeof document !== 'undefined' && root === document) {
        syncStickyBarToastOffset(document);
    }
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initFormProgress(document));
    } else {
        initFormProgress(document);
    }
}

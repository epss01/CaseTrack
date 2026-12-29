export function initCasePeople(doc = document) {
    if (!doc || doc.documentElement?.dataset?.casePeopleBound === 'true') {
        return;
    }

    if (doc.documentElement) {
        doc.documentElement.dataset.casePeopleBound = 'true';
    }

    doc.addEventListener('click', (event) => {
        const add = event.target?.closest?.('.add-row');
        if (add && !add.closest('#case-drawer-fragment, .case-drawer')) {
            const group = add.dataset.group;
            const container = doc.querySelector(`[data-rows="${group}"]`);
            if (!container) return;
            const template = doc.getElementById(`${group}-template`);
            if (!template) return;

            const index = Number(container.dataset.nextIndex || container.children.length);
            container.dataset.nextIndex = String(index + 1);
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', String(index)));

            const form = container.closest('form');
            form?.dispatchEvent(new Event('input', { bubbles: true }));
            form?.dispatchEvent(new CustomEvent('ct:people-updated', { bubbles: true }));
            container.lastElementChild?.querySelector('input[type="text"]')?.focus();

            const empty = doc.querySelector(`[data-empty-group="${group}"]`);
            if (empty) {
                empty.classList.remove('is-visible');
                empty.hidden = true;
            }

            const feedback = doc.querySelector('[data-people-feedback]');
            if (feedback) {
                feedback.textContent = feedback.dataset.addedLabel || 'New person row added.';
            }
            return;
        }

        const remove = event.target?.closest?.('.remove-row');
        if (remove && !remove.closest('#case-drawer-fragment, .case-drawer')) {
            const row = remove.closest('.party-row');
            const container = row?.parentElement;
            if (!row || !container || row.classList.contains('is-removing')) return;

            const group = container.dataset.rows;
            const reduced = typeof window !== 'undefined'
                && window.matchMedia
                && window.matchMedia('(prefers-reduced-motion: reduce)').matches;

            const finishRemoval = () => {
                row.remove();
                const isNowEmpty = container.querySelectorAll('.party-row').length === 0;
                const empty = doc.querySelector(`[data-empty-group="${group}"]`);
                if (empty) {
                    empty.hidden = !isNowEmpty;
                    if (isNowEmpty) {
                        requestAnimationFrame(() => empty.classList.add('is-visible'));
                    }
                }
                const form = container.closest('form');
                form?.dispatchEvent(new Event('input', { bubbles: true }));
                form?.dispatchEvent(new CustomEvent('ct:people-updated', { bubbles: true }));

                const focusTarget = (isNowEmpty ? empty?.querySelector('.add-row') : null)
                    || doc.querySelector(`.add-row[data-group="${group}"]`);
                focusTarget?.focus();

                const feedback = doc.querySelector('[data-people-feedback]');
                if (feedback) {
                    feedback.textContent = feedback.dataset.removedLabel || 'Person row removed.';
                }
            };

            if (reduced) {
                finishRemoval();
            } else {
                row.style.maxHeight = `${row.offsetHeight}px`;
                void row.offsetHeight;
                row.classList.add('is-removing');
                window.setTimeout(finishRemoval, 210);
            }
        }
    });

    doc.addEventListener('change', (event) => {
        const toggle = event.target?.closest?.('[data-remove-toggle]');
        if (!toggle || toggle.closest('#case-drawer-fragment, .case-drawer')) return;
        const row = toggle.closest('.party-row');
        if (!row) return;
        row.classList.toggle('is-marked-removal', toggle.checked);
        const notice = row.querySelector('[data-removal-notice]');
        if (notice) notice.hidden = !toggle.checked;
        row.closest('form')?.dispatchEvent(new CustomEvent('ct:people-updated', { bubbles: true }));
    });
}

if (typeof document !== 'undefined') {
    initCasePeople(document);
}

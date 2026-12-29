export function summarizeMultiSelect(selectedLabels = [], placeholder = 'All') {
    if (selectedLabels.length === 0) {
        return placeholder;
    }
    if (selectedLabels.length === 1) {
        return selectedLabels[0];
    }
    return `${selectedLabels.length} selected`;
}

function buildChipElement(value, label) {
    const chip = document.createElement('span');
    chip.className = 'ct-chip';
    chip.setAttribute('role', 'listitem');
    chip.dataset.chipValue = value;

    const text = document.createElement('span');
    text.className = 'ct-chip__text';
    text.textContent = label;

    const btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'ct-chip__remove';
    btn.dataset.chipRemove = value;
    btn.setAttribute('aria-label', `Remove ${label}`);
    btn.innerHTML = '<svg class="ct-icon" width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>';

    chip.append(text, btn);
    return chip;
}

export function initMultiSelects(root = document) {
    root.querySelectorAll('[data-multiselect]').forEach((container) => {
        if (container.dataset.multiselectBound === 'true') {
            return;
        }
        container.dataset.multiselectBound = 'true';

        const placeholder = container.dataset.placeholder || 'All';
        const triggerEl = container.querySelector('[data-multiselect-trigger]');
        const summaryEl = container.querySelector('[data-multiselect-summary]');
        const chipsEl = container.querySelector('[data-multiselect-chips]');
        const clearBtn = container.querySelector('[data-multiselect-clear]');
        const options = Array.from(container.querySelectorAll('[data-multiselect-option]'));

        const sync = ({ restoreFocusIndex = null } = {}) => {
            const checked = options.filter((opt) => opt.checked);
            const labels = checked.map((opt) => opt.dataset.optionLabel || opt.value);

            if (summaryEl) {
                summaryEl.textContent = summarizeMultiSelect(labels, placeholder);
            }

            if (chipsEl) {
                chipsEl.replaceChildren();
                checked.forEach((opt) => {
                    const label = opt.dataset.optionLabel || opt.value;
                    chipsEl.appendChild(buildChipElement(opt.value, label));
                });
                chipsEl.hidden = checked.length === 0;

                if (restoreFocusIndex !== null) {
                    const remainingButtons = Array.from(chipsEl.querySelectorAll('[data-chip-remove]'));
                    if (remainingButtons.length > 0) {
                        const targetBtn = remainingButtons[Math.min(restoreFocusIndex, remainingButtons.length - 1)];
                        targetBtn?.focus();
                    } else {
                        triggerEl?.focus();
                    }
                }
            }
        };

        options.forEach((opt) => opt.addEventListener('change', () => sync()));

        clearBtn?.addEventListener('click', () => {
            let changed = false;
            options.forEach((opt) => {
                if (opt.checked) {
                    opt.checked = false;
                    changed = true;
                }
            });
            sync();
            if (changed) {
                options[0]?.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        chipsEl?.addEventListener('click', (event) => {
            const removeBtn = event.target.closest('[data-chip-remove]');
            if (!removeBtn) {
                return;
            }
            const currentButtons = Array.from(chipsEl.querySelectorAll('[data-chip-remove]'));
            const removedIndex = currentButtons.indexOf(removeBtn);
            const val = removeBtn.dataset.chipRemove;
            const target = options.find((item) => item.value === val);
            if (target) {
                target.checked = false;
                sync({ restoreFocusIndex: removedIndex >= 0 ? removedIndex : 0 });
                target.dispatchEvent(new Event('change', { bubbles: true }));
            }
        });

        sync();
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initMultiSelects(document));
    } else {
        initMultiSelects(document);
    }
}

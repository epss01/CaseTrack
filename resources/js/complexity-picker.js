const ANCHOR_LABELS = {
    1: '1 of 5 · Straightforward',
    2: '2 of 5',
    3: '3 of 5 · Moderate',
    4: '4 of 5',
    5: '5 of 5 · Highly complex',
};

export function formatComplexityReadout(weight) {
    const num = Number(weight);
    if (!Number.isInteger(num) || num < 1 || num > 5) {
        return 'Not selected';
    }
    return ANCHOR_LABELS[num];
}

export function initComplexityPickers(root = document) {
    root.querySelectorAll('[data-complexity-picker]').forEach((picker) => {
        if (picker.dataset.complexityBound === 'true') {
            return;
        }
        picker.dataset.complexityBound = 'true';

        const inputs = Array.from(picker.querySelectorAll('[data-complexity-input]'));
        const bars = Array.from(picker.querySelectorAll('[data-complexity-bar]'));
        const readoutEl = picker.querySelector('[data-complexity-readout]');
        const barsWrap = picker.querySelector('.ct-complexity__bars');

        let previewWeight = null;

        const getSelectedWeight = () => {
            const checked = inputs.find((input) => input.checked);
            return checked ? Number(checked.value) : null;
        };

        const render = () => {
            const selected = getSelectedWeight();
            const active = previewWeight ?? selected;

            picker.dataset.selectedWeight = selected ? String(selected) : '';
            picker.dataset.previewWeight = previewWeight ? String(previewWeight) : '';

            if (readoutEl) {
                const matchingInput = active ? inputs.find((input) => Number(input.value) === active) : null;
                readoutEl.textContent = matchingInput?.dataset.readout || formatComplexityReadout(active);
                readoutEl.classList.toggle('is-selected', Boolean(selected && previewWeight === null));
                readoutEl.classList.toggle('is-previewing', previewWeight !== null);
            }
        };

        inputs.forEach((input) => {
            input.addEventListener('change', () => {
                previewWeight = null;
                render();
            });
        });

        bars.forEach((bar) => {
            const level = Number(bar.dataset.complexityBar);
            bar.addEventListener('mouseenter', () => {
                previewWeight = level;
                render();
            });
        });

        barsWrap?.addEventListener('mouseleave', () => {
            previewWeight = null;
            render();
        });

        render();
    });
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initComplexityPickers(document));
    } else {
        initComplexityPickers(document);
    }
}

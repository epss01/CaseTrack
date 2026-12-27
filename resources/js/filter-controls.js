import { Collapse, Tooltip } from 'bootstrap';

document.querySelectorAll('[data-filter-toggle], [data-view-toggle], [data-ui-tooltip]').forEach((control) => {
    const tooltip = Tooltip.getOrCreateInstance(control, { trigger: 'hover focus' });
    if (control.closest('[data-worksheet-zoom]')) {
        control.addEventListener('click', () => tooltip.hide());
    }
    control.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') tooltip.hide();
    });
    if (!control.matches('[data-filter-toggle]')) return;

    const panel = document.getElementById(control.getAttribute('aria-controls'));
    const summary = control.dataset.filterSummaryTarget
        ? document.getElementById(control.dataset.filterSummaryTarget)
        : control.closest('[data-filter-controls]').querySelector('[data-filter-summary]');
    const update = (expanded) => {
        const label = expanded ? control.dataset.hideLabel : control.dataset.showLabel;
        control.setAttribute('aria-expanded', String(expanded));
        control.setAttribute('aria-label', label);
        tooltip.setContent({ '.tooltip-inner': label });
        if (summary) summary.hidden = expanded;
    };
    panel.addEventListener('show.bs.collapse', () => update(true));
    panel.addEventListener('hide.bs.collapse', () => update(false));
    document.querySelectorAll('a[href="#from"]').forEach((link) => {
        const field = panel.querySelector('#from');
        if (!field) return;
        link.addEventListener('click', (event) => {
            event.preventDefault();
            if (panel.classList.contains('show')) {
                field.scrollIntoView({ behavior: 'auto', block: 'center' });
                field.focus();
                return;
            }
            if (!panel.classList.contains('collapsing')) {
                panel.addEventListener('shown.bs.collapse', () => {
                    field.scrollIntoView({ behavior: 'auto', block: 'center' });
                    field.focus();
                }, { once: true });
                Collapse.getOrCreateInstance(panel, { toggle: false }).show();
            }
        });
    });
});

document.querySelectorAll('a[data-profile-jump]').forEach((link) => {
    link.addEventListener('click', () => {
        const target = document.getElementById(link.dataset.profileJump);
        if (target && target.tagName === 'DETAILS') {
            target.open = true;
        }
    });
});

document.querySelectorAll('.record-spacing').forEach((page) => page.classList.add('filters-ready'));

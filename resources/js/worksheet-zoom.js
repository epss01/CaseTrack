export function initWorksheetZoom(view) {
    const levels = [50, 75, 90, 100, 110, 125];
    const defaultIndex = levels.indexOf(100);
    let index = defaultIndex;
    const toolbar = view.querySelector('[data-worksheet-zoom]');
    const table = view.querySelector('.chr-worksheet');
    const zoomOut = toolbar.querySelector('[data-zoom-out]');
    const zoomIn = toolbar.querySelector('[data-zoom-in]');
    const reset = toolbar.querySelector('[data-zoom-reset]');
    const percentage = toolbar.querySelector('[data-zoom-value]');

    const render = () => {
        table.style.zoom = String(levels[index] / 100);
        percentage.textContent = `${levels[index]}%`;
        // ARIA-disabled keeps the focused control in place when a limit is reached.
        zoomOut.setAttribute('aria-disabled', String(index === 0));
        zoomIn.setAttribute('aria-disabled', String(index === levels.length - 1));
        zoomOut.classList.toggle('disabled', index === 0);
        zoomIn.classList.toggle('disabled', index === levels.length - 1);
    };
    const change = (next) => {
        const bounded = Math.max(0, Math.min(levels.length - 1, next));
        if (bounded === index) return;
        index = bounded;
        render();
    };
    zoomOut.addEventListener('click', () => change(index - 1));
    zoomIn.addEventListener('click', () => change(index + 1));
    reset.addEventListener('click', () => change(defaultIndex));
    render();
    toolbar.hidden = false;
}

if (typeof document !== 'undefined' && globalThis.CSS?.supports('zoom', '1')) {
    document.querySelectorAll('[data-worksheet-view]').forEach(initWorksheetZoom);
}

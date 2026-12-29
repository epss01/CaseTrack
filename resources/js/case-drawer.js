import { Modal, Tooltip } from 'bootstrap';
import { initComplexityPickers } from './complexity-picker';
import { initFormProgress } from './form-progress';
import { initPasswordControls } from './password-controls';

const drawer = document.getElementById('caseDrawer');
const backdrop = document.getElementById('caseDrawerBackdrop');

if (drawer && backdrop) {
    const bodyEl = document.getElementById('caseDrawerBody');
    const contentEl = drawer.querySelector('[data-drawer-content]');
    const loadingEl = drawer.querySelector('[data-drawer-loading]');
    const titleEl = drawer.querySelector('#case-drawer-title');
    const subtitleEl = drawer.querySelector('[data-drawer-subtitle]');
    const statusEl = drawer.querySelector('[data-drawer-status]');
    const fullPageLink = drawer.querySelector('[data-drawer-fullpage]');
    const backBtn = drawer.querySelector('[data-drawer-back]');
    const prevBtn = drawer.querySelector('[data-drawer-prev]');
    const nextBtn = drawer.querySelector('[data-drawer-next]');
    const navGroup = drawer.querySelector('[data-drawer-nav-group]');
    const maximizeBtn = drawer.querySelector('[data-drawer-maximize]');
    const closeBtn = drawer.querySelector('[data-drawer-close]');

    const FOCUSABLE_SELECTOR = [
        'a[href]',
        'button:not([disabled])',
        'input:not([disabled]):not([type="hidden"])',
        'select:not([disabled])',
        'textarea:not([disabled])',
        '[tabindex]:not([tabindex="-1"])',
    ].join(', ');

    let caseItems = [];
    let currentIndex = -1;
    let currentCaseUrl = '';
    let lastTrigger = null;
    let activeAbort = null;
    let drawerMutated = false;
    let isSubmitting = false;

    const backgroundLandmarks = () => Array.from(
        document.querySelectorAll('.skip-link, nav.workspace-nav, main#content')
    );

    const setBackgroundInert = (inert) => {
        backgroundLandmarks().forEach((el) => {
            el.inert = inert;
        });
    };

    const getFocusableInDrawer = () => Array.from(drawer.querySelectorAll(FOCUSABLE_SELECTOR))
        .filter((el) => !el.closest('[hidden]') && el.offsetParent !== null);

    const collectCaseItems = () => {
        const seen = new Set();
        const items = [];
        document.querySelectorAll('a[data-case-drawer]').forEach((link) => {
            const href = link.getAttribute('href');
            if (!href || seen.has(href)) return;
            seen.add(href);
            items.push({
                url: href,
                docket: link.dataset.drawerDocket || '',
                title: link.dataset.drawerTitle || '',
                tab: link.dataset.drawerTab || 'overview',
                element: link,
            });
        });
        return items;
    };

    const closeOpenModals = () => {
        document.querySelectorAll('.modal.show').forEach((modalEl) => {
            Modal.getInstance(modalEl)?.hide();
        });
    };

    const disposeEmbeddedTooltips = () => {
        contentEl.querySelectorAll('[data-ui-tooltip]').forEach((control) => {
            Tooltip.getInstance(control)?.dispose();
        });
    };

    const isLoginResponse = (response, doc) => {
        try {
            if (response.url && new URL(response.url, window.location.origin).pathname === '/login') {
                return true;
            }
        } catch {
            // Fall through to DOM check.
        }
        return Boolean(doc?.body?.classList.contains('guest-page') || doc?.querySelector('form[action$="/login"]'));
    };

    const restoreDrawerFocus = () => {
        const active = document.activeElement;
        if (!active || !drawer.contains(active) || active.closest('[hidden]') || active.hidden) {
            titleEl.focus();
        }
    };

    const updateNavButtons = () => {
        const hasSeries = caseItems.length > 1 && currentIndex >= 0;
        navGroup.hidden = !hasSeries;
        prevBtn.disabled = !hasSeries || currentIndex <= 0;
        nextBtn.disabled = !hasSeries || currentIndex >= caseItems.length - 1;
    };

    const setLoading = (loading) => {
        loadingEl.hidden = !loading;
        if (loading) {
            contentEl.setAttribute('aria-busy', 'true');
        } else {
            contentEl.removeAttribute('aria-busy');
        }
    };

    const initEmbeddedControls = () => {
        contentEl.querySelectorAll('[data-ui-tooltip]').forEach((control) => {
            Tooltip.getOrCreateInstance(control, { trigger: 'hover focus' });
        });
        initFormProgress(contentEl);
        initPasswordControls(contentEl);
        initComplexityPickers(contentEl);
    };

    const activateTab = (tabName) => {
        const tabs = contentEl.querySelectorAll('[data-drawer-tab]');
        const panels = contentEl.querySelectorAll('[data-drawer-panel]');
        tabs.forEach((tab) => {
            const active = tab.dataset.drawerTab === tabName;
            tab.setAttribute('aria-selected', String(active));
            tab.tabIndex = active ? 0 : -1;
        });
        panels.forEach((panel) => {
            panel.hidden = panel.dataset.drawerPanel !== tabName;
        });
    };

    const renderShowFragment = (fragment, preferredTab = 'overview') => {
        disposeEmbeddedTooltips();
        contentEl.replaceChildren(fragment);
        currentCaseUrl = fragment.dataset.fullUrl || currentCaseUrl;
        titleEl.textContent = fragment.dataset.docket || 'Case details';
        subtitleEl.textContent = fragment.dataset.title || '';
        fullPageLink.href = currentCaseUrl;
        backBtn.hidden = true;

        const statusTemplate = fragment.querySelector('template[data-drawer-status-template]');
        statusEl.replaceChildren();
        if (statusTemplate) {
            statusEl.appendChild(statusTemplate.content.cloneNode(true));
        }

        const toastTemplate = fragment.querySelector('template[data-drawer-toast-template]');
        if (toastTemplate && window.CaseTrackToast) {
            const toastMessage = toastTemplate.content.textContent?.trim();
            if (toastMessage) {
                window.CaseTrackToast.show({
                    type: toastTemplate.dataset.toastType || 'success',
                    message: toastMessage,
                });
            }
        }

        const targetTab = contentEl.querySelector(`[data-drawer-tab="${preferredTab}"]`) ? preferredTab : 'overview';
        activateTab(targetTab);
        initEmbeddedControls();
        bodyEl.scrollTop = 0;
        restoreDrawerFocus();
    };

    const renderSubViewHtml = (doc, subviewTitle, url) => {
        const mainContent = doc.querySelector('#content .card') || doc.querySelector('#content');
        if (!mainContent) {
            window.location.href = url;
            return;
        }
        disposeEmbeddedTooltips();
        const wrapper = document.createElement('div');
        wrapper.className = 'case-drawer__subview';
        const imported = document.importNode(mainContent, true);

        // Route cancel links and cross-links back through the drawer cleanly.
        imported.querySelectorAll('a[href]').forEach((link) => {
            const href = link.getAttribute('href');
            if (!href) return;
            if (currentCaseUrl && (href === currentCaseUrl || href.startsWith(`${currentCaseUrl}?`) || href.startsWith(`${currentCaseUrl}#`))) {
                link.dataset.drawerReturn = '1';
            } else if (/\/cases\/\d+\/(edit|timeline\/edit|reassign|delete)(\?|$)/.test(href)) {
                link.dataset.drawerLoad = '1';
                link.dataset.drawerSubview = link.textContent.trim();
            }
        });

        wrapper.appendChild(imported);
        contentEl.replaceChildren(wrapper);
        backBtn.hidden = false;
        fullPageLink.href = url;
        if (subviewTitle) {
            subtitleEl.textContent = subviewTitle;
        }
        initEmbeddedControls();
        bodyEl.scrollTop = 0;
        restoreDrawerFocus();
    };

    const renderError = (message, fallbackUrl) => {
        disposeEmbeddedTooltips();
        const safeUrl = fallbackUrl || currentCaseUrl || '#';
        contentEl.innerHTML = '';
        const box = document.createElement('div');
        box.className = 'alert alert-danger';
        box.setAttribute('role', 'alert');
        box.setAttribute('tabindex', '-1');

        const text = document.createElement('p');
        text.className = 'mb-2';
        text.textContent = message;
        box.appendChild(text);

        if (safeUrl && safeUrl !== '#') {
            const link = document.createElement('a');
            link.href = safeUrl;
            link.className = 'btn btn-sm btn-outline-danger';
            link.textContent = 'Open full page';
            box.appendChild(link);
        }
        contentEl.appendChild(box);
        window.CaseTrackToast?.error(message);
        box.focus();
    };

    const loadUrl = async (url, { subviewTitle = null, preferredTab = 'overview' } = {}) => {
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();
        setLoading(true);

        try {
            const response = await fetch(url, {
                method: 'GET',
                headers: {
                    'X-CaseTrack-Drawer': '1',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'text/html',
                },
                credentials: 'same-origin',
                signal: activeAbort.signal,
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }
            if (response.status === 403) {
                renderError('You are not authorized to view or modify this case.', url);
                return;
            }
            if (!response.ok) {
                renderError('Could not load this case panel right now. Open the full page to inspect the latest record.', url);
                return;
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (isLoginResponse(response, doc)) {
                window.location.href = '/login';
                return;
            }

            const fragment = doc.getElementById('case-drawer-fragment');
            if (fragment) {
                renderShowFragment(document.importNode(fragment, true), preferredTab);
            } else {
                renderSubViewHtml(doc, subviewTitle, response.url || url);
            }
        } catch (error) {
            if (error.name === 'AbortError') return;
            renderError('Network interruption while loading this case. Check the full page before retrying.', url);
        } finally {
            setLoading(false);
        }
    };

    const openDrawer = (url, triggerEl = null, preferredTab = 'overview') => {
        closeOpenModals();
        caseItems = collectCaseItems();
        currentIndex = caseItems.findIndex((item) => item.url === url);
        currentCaseUrl = url;
        lastTrigger = triggerEl || document.activeElement;

        if (currentIndex >= 0) {
            titleEl.textContent = caseItems[currentIndex].docket || 'Case details';
            subtitleEl.textContent = caseItems[currentIndex].title || '';
        }
        statusEl.replaceChildren();
        fullPageLink.href = url;
        backBtn.hidden = true;
        updateNavButtons();

        setBackgroundInert(true);
        backdrop.hidden = false;
        drawer.hidden = false;
        document.body.classList.add('case-drawer-open');
        requestAnimationFrame(() => {
            backdrop.classList.add('is-open');
            drawer.classList.add('is-open');
            titleEl.focus();
        });

        loadUrl(url, { preferredTab });
    };

    const closeDrawer = () => {
        if (drawer.hidden) return;
        if (activeAbort) activeAbort.abort();
        disposeEmbeddedTooltips();
        backdrop.classList.remove('is-open');
        drawer.classList.remove('is-open');
        document.body.classList.remove('case-drawer-open');
        setBackgroundInert(false);

        const finish = () => {
            backdrop.hidden = true;
            drawer.hidden = true;
            if (drawerMutated) {
                drawerMutated = false;
                window.location.reload();
                return;
            }
            if (lastTrigger && typeof lastTrigger.focus === 'function' && document.contains(lastTrigger)) {
                lastTrigger.focus();
            }
        };

        const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
        if (reduced) {
            finish();
        } else {
            window.setTimeout(finish, 180);
        }
    };

    // Intercept case links marked for the slide-over drawer.
    document.addEventListener('click', (event) => {
        if (event.defaultPrevented || event.button !== 0 || event.metaKey || event.ctrlKey || event.shiftKey || event.altKey) {
            return;
        }
        const link = event.target.closest('a[data-case-drawer]');
        if (!link) return;

        event.preventDefault();
        openDrawer(link.getAttribute('href'), link, link.dataset.drawerTab || 'overview');
    });

    // Controls inside the sticky header.
    closeBtn.addEventListener('click', closeDrawer);
    backdrop.addEventListener('click', closeDrawer);

    backBtn.addEventListener('click', () => {
        if (currentCaseUrl) {
            loadUrl(currentCaseUrl);
        }
    });

    prevBtn.addEventListener('click', () => {
        if (currentIndex > 0) {
            currentIndex -= 1;
            const item = caseItems[currentIndex];
            currentCaseUrl = item.url;
            updateNavButtons();
            loadUrl(item.url, { preferredTab: item.tab });
        }
    });

    nextBtn.addEventListener('click', () => {
        if (currentIndex >= 0 && currentIndex < caseItems.length - 1) {
            currentIndex += 1;
            const item = caseItems[currentIndex];
            currentCaseUrl = item.url;
            updateNavButtons();
            loadUrl(item.url, { preferredTab: item.tab });
        }
    });

    maximizeBtn.addEventListener('click', () => {
        const maximized = drawer.classList.toggle('is-maximized');
        maximizeBtn.setAttribute('aria-pressed', String(maximized));
        const label = maximized ? maximizeBtn.dataset.labelRestore : maximizeBtn.dataset.labelMaximize;
        maximizeBtn.setAttribute('aria-label', label);
        maximizeBtn.setAttribute('title', label);
        maximizeBtn.querySelector('[data-icon-maximize]').hidden = maximized;
        maximizeBtn.querySelector('[data-icon-restore]').hidden = !maximized;
    });

    document.addEventListener('keydown', (event) => {
        if (drawer.hidden) return;
        if (event.key === 'Escape') {
            event.preventDefault();
            closeDrawer();
            return;
        }
        if (event.key === 'Tab') {
            const focusables = getFocusableInDrawer();
            if (!focusables.length) {
                event.preventDefault();
                titleEl.focus();
                return;
            }
            const first = focusables[0];
            const last = focusables[focusables.length - 1];
            if (event.shiftKey && (document.activeElement === first || !drawer.contains(document.activeElement))) {
                event.preventDefault();
                last.focus();
            } else if (!event.shiftKey && (document.activeElement === last || !drawer.contains(document.activeElement))) {
                event.preventDefault();
                first.focus();
            }
            return;
        }
        if (event.altKey && event.key === 'ArrowLeft' && !prevBtn.disabled) {
            event.preventDefault();
            prevBtn.click();
        } else if (event.altKey && event.key === 'ArrowRight' && !nextBtn.disabled) {
            event.preventDefault();
            nextBtn.click();
        }
    });

    // Tab switching, inline subview loading, and dynamic party rows inside the drawer.
    contentEl.addEventListener('click', (event) => {
        const tab = event.target.closest('[data-drawer-tab]');
        if (tab) {
            activateTab(tab.dataset.drawerTab);
            return;
        }

        const returnLink = event.target.closest('a[data-drawer-return]');
        if (returnLink && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            event.preventDefault();
            loadUrl(currentCaseUrl);
            return;
        }

        const loadLink = event.target.closest('a[data-drawer-load]');
        if (loadLink && !event.metaKey && !event.ctrlKey && !event.shiftKey) {
            event.preventDefault();
            loadUrl(loadLink.getAttribute('href'), {
                subviewTitle: loadLink.dataset.drawerSubview || loadLink.textContent.trim(),
            });
            return;
        }

        const add = event.target.closest('.add-row');
        if (add) {
            const group = add.dataset.group;
            const container = contentEl.querySelector(`[data-rows="${group}"]`);
            const template = contentEl.querySelector(`#${group}-template`);
            if (!container || !template) return;
            const index = Number(container.dataset.nextIndex || container.children.length);
            container.dataset.nextIndex = index + 1;
            container.insertAdjacentHTML('beforeend', template.innerHTML.replaceAll('__INDEX__', index));
            const form = container.closest('form');
            form?.dispatchEvent(new Event('input', { bubbles: true }));
            form?.dispatchEvent(new CustomEvent('ct:people-updated', { bubbles: true }));
            container.lastElementChild?.querySelector('input[type="text"]')?.focus();
            const empty = contentEl.querySelector(`[data-empty-group="${group}"]`);
            if (empty) {
                empty.classList.remove('is-visible');
                empty.hidden = true;
            }
            const feedback = contentEl.querySelector('[data-people-feedback]');
            if (feedback) feedback.textContent = 'New person row added.';
            return;
        }

        const remove = event.target.closest('.remove-row');
        if (remove) {
            const row = remove.closest('.party-row');
            const container = row?.parentElement;
            if (!row || !container || row.classList.contains('is-removing')) return;
            const group = container.dataset.rows;
            const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
            const finishRemoval = () => {
                row.remove();
                const empty = contentEl.querySelector(`[data-empty-group="${group}"]`);
                const isNowEmpty = container.querySelectorAll('.party-row').length === 0;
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
                    || contentEl.querySelector(`.add-row[data-group="${group}"]`);
                focusTarget?.focus();
                const feedback = contentEl.querySelector('[data-people-feedback]');
                if (feedback) feedback.textContent = 'Unsaved person row removed.';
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

    contentEl.addEventListener('change', (event) => {
        const toggle = event.target.closest('[data-remove-toggle]');
        if (!toggle) return;
        const row = toggle.closest('.party-row');
        if (!row) return;
        row.classList.toggle('is-marked-removal', toggle.checked);
        const notice = row.querySelector('[data-removal-notice]');
        if (notice) notice.hidden = !toggle.checked;
        row.closest('form')?.dispatchEvent(new CustomEvent('ct:people-updated', { bubbles: true }));
    });

    // Keyboard navigation between tabs (ArrowLeft / ArrowRight / Home / End).
    contentEl.addEventListener('keydown', (event) => {
        const tab = event.target.closest('[data-drawer-tab]');
        if (!tab) return;
        const tabs = Array.from(contentEl.querySelectorAll('[data-drawer-tab]'));
        const index = tabs.indexOf(tab);
        if (index < 0) return;

        let next = null;
        if (event.key === 'ArrowRight') next = tabs[(index + 1) % tabs.length];
        else if (event.key === 'ArrowLeft') next = tabs[(index - 1 + tabs.length) % tabs.length];
        else if (event.key === 'Home') next = tabs[0];
        else if (event.key === 'End') next = tabs[tabs.length - 1];
        if (!next) return;

        event.preventDefault();
        activateTab(next.dataset.drawerTab);
        next.focus();
    });

    const fieldNameToBracket = (field) => {
        const parts = field.split('.');
        if (parts.length <= 1) return field;
        return parts[0] + parts.slice(1).map((segment) => `[${segment}]`).join('');
    };

    const findFormControl = (form, field) => {
        const names = [fieldNameToBracket(field), field];
        for (const name of names) {
            const control = form.querySelector(`[name="${CSS.escape(name)}"]:not([type="hidden"])`);
            if (control) return control;
        }
        return null;
    };

    const renderFormErrors = (form, errors, headingOverride = null) => {
        form.querySelectorAll('[data-drawer-error-banner], [data-drawer-field-error]').forEach((el) => el.remove());
        form.querySelectorAll('.is-invalid').forEach((el) => {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });

        const entries = Object.entries(errors || {});
        if (!entries.length) return;

        const isLockConflict = Object.prototype.hasOwnProperty.call(errors, 'lock_version');
        const banner = document.createElement('div');
        banner.className = isLockConflict ? 'alert alert-warning mb-3' : 'alert alert-danger mb-3';
        banner.setAttribute('role', 'alert');
        banner.setAttribute('tabindex', '-1');
        banner.dataset.drawerErrorBanner = '1';

        const heading = document.createElement('p');
        heading.className = 'fw-semibold mb-1';
        heading.textContent = headingOverride || (isLockConflict
            ? 'This case changed while you were editing.'
            : 'Please correct the highlighted fields.');
        banner.appendChild(heading);

        const list = document.createElement('ul');
        list.className = 'mb-0';
        entries.forEach(([field, messages]) => {
            const firstMessage = Array.isArray(messages) ? messages[0] : String(messages);
            const li = document.createElement('li');
            li.textContent = firstMessage;
            list.appendChild(li);

            const input = findFormControl(form, field);
            if (input) {
                input.classList.add('is-invalid');
                input.setAttribute('aria-invalid', 'true');
                const note = document.createElement('div');
                note.className = 'invalid-feedback d-block';
                note.dataset.drawerFieldError = '1';
                note.textContent = firstMessage;
                const anchor = input.closest('.ct-complexity__bars')
                    || input.closest('.ct-segmented')
                    || input.closest('.form-floating')
                    || input.closest('.form-check')
                    || input;
                anchor.insertAdjacentElement('afterend', note);
            }
        });
        banner.appendChild(list);

        if (isLockConflict && currentCaseUrl) {
            const reloadBtn = document.createElement('button');
            reloadBtn.type = 'button';
            reloadBtn.className = 'btn btn-sm btn-outline-primary mt-2';
            reloadBtn.textContent = 'Reload latest case';
            reloadBtn.addEventListener('click', () => loadUrl(currentCaseUrl));
            banner.appendChild(reloadBtn);
        }

        form.prepend(banner);
        bodyEl.scrollTop = 0;
        banner.focus();
    };

    // Submit Edit, Timeline, Closure, and Reassign forms inside the drawer
    // while preserving CSRF, submission-id, lock_version, and server redirects.
    // DELETE forms submit natively so the redirect to /cases keeps its flash banner.
    contentEl.addEventListener('submit', async (event) => {
        const form = event.target.closest('form');
        if (!form) return;

        if (form.querySelector('input[name="_method"][value="DELETE"]')) {
            return;
        }

        event.preventDefault();
        if (isSubmitting) return;
        isSubmitting = true;

        const submitBtn = form.querySelector('button[type="submit"]');
        if (submitBtn) submitBtn.setAttribute('aria-disabled', 'true');
        setLoading(true);

        try {
            const response = await fetch(form.getAttribute('action'), {
                method: (form.getAttribute('method') || 'POST').toUpperCase(),
                body: new FormData(form),
                headers: {
                    'X-CaseTrack-Drawer': '1',
                    'X-Requested-With': 'XMLHttpRequest',
                    'Accept': 'application/json, text/html;q=0.9',
                },
                credentials: 'same-origin',
            });

            if (response.status === 401) {
                window.location.href = '/login';
                return;
            }
            if (response.status === 403) {
                renderError('Your permissions changed or you are not authorized to complete this action.', currentCaseUrl);
                return;
            }
            if (response.status === 422) {
                const payload = await response.json().catch(() => null);
                renderFormErrors(form, payload?.errors || { form: [payload?.message || 'Validation failed.'] });
                return;
            }
            if (response.status === 409 || response.status === 419) {
                const payload = await response.json().catch(() => null);
                const fallbackMessage = response.status === 419
                    ? 'Your session token expired. Reload the page to refresh your session before trying again.'
                    : 'This submission conflicted with an earlier request. Review the latest record before retrying.';
                renderFormErrors(
                    form,
                    { form: [payload?.message || fallbackMessage] },
                    response.status === 419 ? 'Session expired' : 'Submission conflict'
                );
                return;
            }
            if (!response.ok) {
                renderError('Could not confirm whether the change was saved. Open the full case page to verify before trying again.', currentCaseUrl);
                return;
            }

            const html = await response.text();
            const doc = new DOMParser().parseFromString(html, 'text/html');
            if (isLoginResponse(response, doc)) {
                window.location.href = '/login';
                return;
            }

            const fragment = doc.getElementById('case-drawer-fragment');
            if (fragment) {
                drawerMutated = true;
                renderShowFragment(document.importNode(fragment, true), 'overview');
                return;
            }

            if (response.url && /\/cases(\?|$)/.test(response.url)) {
                window.location.href = response.url;
                return;
            }

            renderSubViewHtml(doc, subtitleEl.textContent, response.url || currentCaseUrl);
        } catch {
            renderError('Connection was interrupted before confirmation. Check the full case page to inspect the saved state before retrying.', currentCaseUrl);
        } finally {
            isSubmitting = false;
            setLoading(false);
            if (submitBtn) submitBtn.removeAttribute('aria-disabled');
        }
    });
}

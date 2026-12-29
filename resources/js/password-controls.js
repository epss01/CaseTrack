const EYE_SVG = '<svg class="ct-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
const EYE_OFF_SVG = '<svg class="ct-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94"/><path d="M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';

const utf8ByteLength = (str) => new TextEncoder().encode(str).length;

export function evaluatePasswordRequirements(password = '', confirmation = '') {
    const value = String(password ?? '');
    const confirmValue = String(confirmation ?? '');

    const checks = {
        length: value.length >= 8 && utf8ByteLength(value) <= 72,
        case: /\p{Lu}/u.test(value) && /\p{Ll}/u.test(value),
        number: /\p{N}/u.test(value),
        symbol: /[\p{P}\p{S}]/u.test(value),
        match: value.length > 0 && confirmValue === value,
    };

    const metCount = Object.values(checks).filter(Boolean).length;
    const total = Object.keys(checks).length;

    return {
        checks,
        metCount,
        total,
        allMet: metCount === total,
    };
}

function initPasswordToggles(root = document) {
    root.querySelectorAll('[data-password-toggle]').forEach((button) => {
        if (button.dataset.passwordToggleBound === 'true') {
            return;
        }
        button.dataset.passwordToggleBound = 'true';

        const targetId = button.getAttribute('aria-controls');
        const input = targetId ? document.getElementById(targetId) : null;
        if (!input) {
            return;
        }

        button.addEventListener('click', () => {
            const showing = input.type === 'text';
            input.type = showing ? 'password' : 'text';
            button.setAttribute('aria-pressed', showing ? 'false' : 'true');
            button.setAttribute(
                'aria-label',
                showing
                    ? (button.dataset.showLabel || 'Show password')
                    : (button.dataset.hideLabel || 'Hide password')
            );
            const iconSlot = button.querySelector('[data-password-toggle-icon]');
            if (iconSlot) {
                iconSlot.innerHTML = showing ? EYE_SVG : EYE_OFF_SVG;
            }
        });
    });
}

function initPasswordChecklists(root = document) {
    root.querySelectorAll('[data-password-checklist]').forEach((panel) => {
        if (panel.dataset.passwordChecklistBound === 'true') {
            return;
        }
        panel.dataset.passwordChecklistBound = 'true';

        const sourceId = panel.dataset.passwordSource;
        const confirmId = panel.dataset.passwordConfirm;
        const sourceInput = sourceId ? document.getElementById(sourceId) : null;
        const confirmInput = confirmId ? document.getElementById(confirmId) : null;
        if (!sourceInput) {
            return;
        }

        let interacted = panel.dataset.initiallyVisible === 'true';
        let blurredOnce = false;

        const summaryEl = panel.querySelector('[data-password-summary]');
        const meterEl = panel.querySelector('[data-password-meter]');

        const update = ({ reveal = false } = {}) => {
            if (reveal) {
                interacted = true;
            }
            if (interacted) {
                panel.hidden = false;
                panel.classList.add('is-visible');
            }

            const result = evaluatePasswordRequirements(sourceInput.value, confirmInput ? confirmInput.value : '');
            const hasTyped = sourceInput.value.length > 0 || (confirmInput && confirmInput.value.length > 0);

            panel.querySelectorAll('[data-password-rule]').forEach((item) => {
                const ruleKey = item.dataset.passwordRule;
                const met = Boolean(result.checks[ruleKey]);
                item.classList.toggle('is-met', met);
                item.classList.toggle('is-unmet', !met && (blurredOnce || (ruleKey === 'match' && confirmInput && confirmInput.value.length > 0)));
                item.dataset.ruleMet = met ? 'true' : 'false';
            });

            if (summaryEl) {
                summaryEl.textContent = `${result.metCount} of ${result.total} requirements met`;
            }

            if (meterEl) {
                const pct = Math.round((result.metCount / result.total) * 100);
                meterEl.style.width = `${pct}%`;
                meterEl.dataset.state = result.allMet ? 'complete' : (hasTyped ? 'progress' : 'idle');
            }
        };

        sourceInput.addEventListener('focus', () => update({ reveal: true }));
        sourceInput.addEventListener('input', () => update({ reveal: true }));
        sourceInput.addEventListener('blur', () => {
            if (sourceInput.value.length > 0) {
                blurredOnce = true;
            }
            update();
        });

        if (confirmInput) {
            confirmInput.addEventListener('focus', () => update({ reveal: true }));
            confirmInput.addEventListener('input', () => update({ reveal: true }));
            confirmInput.addEventListener('blur', () => {
                if (confirmInput.value.length > 0) {
                    blurredOnce = true;
                }
                update();
            });
        }

        panel.addEventListener('ct:password-reset', () => {
            interacted = false;
            blurredOnce = false;
            panel.hidden = true;
            panel.classList.remove('is-visible');
            update();
        });

        update();
    });
}

function initAdminPasswordResetModal() {
    const modalEl = document.getElementById('adminPasswordResetModal');
    if (!modalEl || modalEl.dataset.resetModalBound === 'true') {
        return;
    }
    modalEl.dataset.resetModalBound = 'true';

    const form = modalEl.querySelector('[data-admin-reset-form]');
    const userLabel = modalEl.querySelector('[data-admin-reset-user]');
    const userIdInput = modalEl.querySelector('[data-admin-reset-user-id]');
    const userNameInput = modalEl.querySelector('[data-admin-reset-user-name]');
    const passwordInput = modalEl.querySelector('#admin_reset_password');
    const confirmInput = modalEl.querySelector('#admin_reset_password_confirmation');
    const checklist = modalEl.querySelector('[data-password-checklist]');

    modalEl.addEventListener('show.bs.modal', (event) => {
        const trigger = event.relatedTarget;
        if (!trigger || !form) {
            return;
        }
        const url = trigger.dataset.resetUrl;
        const name = trigger.dataset.userName || '';
        const username = trigger.dataset.userUsername || '';
        const userId = trigger.dataset.userId || '';

        if (url) {
            form.setAttribute('action', url);
            form.dataset.submitContext = name;
        }
        if (userLabel) {
            userLabel.textContent = username ? `${name} (${username})` : name;
        }
        if (userIdInput) {
            userIdInput.value = userId;
        }
        if (userNameInput) {
            userNameInput.value = username ? `${name} (${username})` : name;
        }
        if (passwordInput) {
            passwordInput.value = '';
            passwordInput.type = 'password';
            passwordInput.classList.remove('is-invalid');
            passwordInput.removeAttribute('aria-invalid');
        }
        if (confirmInput) {
            confirmInput.value = '';
            confirmInput.type = 'password';
            confirmInput.classList.remove('is-invalid');
        }
        modalEl.querySelectorAll('[data-password-toggle]').forEach((toggleBtn) => {
            toggleBtn.setAttribute('aria-pressed', 'false');
            toggleBtn.setAttribute('aria-label', toggleBtn.dataset.showLabel || 'Show password');
            const iconSlot = toggleBtn.querySelector('[data-password-toggle-icon]');
            if (iconSlot) {
                iconSlot.innerHTML = EYE_SVG;
            }
        });
        modalEl.querySelectorAll('[data-reset-server-error]').forEach((el) => el.remove());
        if (checklist) {
            checklist.dispatchEvent(new CustomEvent('ct:password-reset'));
        }
    });

    modalEl.addEventListener('shown.bs.modal', () => {
        passwordInput?.focus();
    });

    if (modalEl.dataset.reopenOnLoad === 'true') {
        window.bootstrap?.Modal?.getOrCreateInstance(modalEl).show();
    }
}

export function initPasswordControls(root = document) {
    initPasswordToggles(root);
    initPasswordChecklists(root);
    initAdminPasswordResetModal();
}

if (typeof document !== 'undefined') {
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initPasswordControls(document));
    } else {
        initPasswordControls(document);
    }
}

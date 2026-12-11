/*
 * Small progressive enhancements. Everything works without them except the collapse toggle,
 * the password visibility button and the submit lock on the login form.
 */

const root = document.documentElement;

// Collapse the sidebar to icons (large screens); the state survives reloads and is restored before first paint by the layout head.
document.querySelectorAll('[data-sidebar-toggle]').forEach((button) => {
    const sync = () => {
        const collapsed = root.classList.contains('sidebar-collapsed');

        button.setAttribute('aria-pressed', String(collapsed));
        button.setAttribute('aria-label', collapsed ? button.dataset.labelExpand : button.dataset.labelCollapse);
    };

    sync();
    button.addEventListener('click', () => {
        const collapsed = root.classList.toggle('sidebar-collapsed');

        try {
            localStorage.setItem('acm.sidebar', collapsed ? 'collapsed' : 'expanded');
        } catch (error) {
            // Storage can be unavailable (private mode); the toggle still works for this page.
        }

        sync();
    });
});

// Esc closes the mobile drawer.
document.addEventListener('keydown', (event) => {
    const drawer = document.getElementById('app-drawer');

    if (event.key === 'Escape' && drawer && drawer.checked) {
        drawer.checked = false;
    }
});

// Show or hide a password field.
document.querySelectorAll('[data-password-toggle]').forEach((button) => {
    const input = document.getElementById(button.dataset.passwordToggle);

    if (!input) {
        return;
    }

    button.addEventListener('click', () => {
        const visible = input.type === 'text';

        input.type = visible ? 'password' : 'text';
        button.setAttribute('aria-pressed', String(!visible));
        button.setAttribute('aria-label', visible ? button.dataset.labelShow : button.dataset.labelHide);
        button.querySelectorAll('[data-icon-show]').forEach((icon) => icon.classList.toggle('hidden', !visible));
        button.querySelectorAll('[data-icon-hide]').forEach((icon) => icon.classList.toggle('hidden', visible));
    });
});

// Lock the submit button while a form is being sent, so it cannot be submitted twice.
document.querySelectorAll('form[data-submit-lock]').forEach((form) => {
    const button = form.querySelector('[data-submit-button]');

    form.addEventListener('submit', () => {
        if (!button) {
            return;
        }

        button.disabled = true;
        button.querySelector('[data-submit-spinner]')?.classList.remove('hidden');
    });

    // Back/forward cache can restore the page with the button still locked.
    window.addEventListener('pageshow', () => {
        if (button) {
            button.disabled = false;
            button.querySelector('[data-submit-spinner]')?.classList.add('hidden');
        }
    });
});

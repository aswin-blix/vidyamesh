/**
 * Keeps keyboard focus inside a dialog while it is open, closes it on Escape,
 * and puts focus back where it was when it closes (WCAG 2.1.2, 2.4.3).
 */
const FOCUSABLE = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), [tabindex]:not([tabindex="-1"])';

export function trapFocus(container, onEscape) {
    const previous = document.activeElement;

    const focusables = () => [...container.querySelectorAll(FOCUSABLE)].filter((el) => !el.hidden && el.offsetParent !== null);

    const onKeydown = (event) => {
        if (event.key === 'Escape') {
            event.stopPropagation();
            onEscape();
            return;
        }
        if (event.key !== 'Tab') return;

        const items = focusables();
        if (!items.length) {
            event.preventDefault();
            return;
        }
        const first = items[0];
        const last = items[items.length - 1];
        if (event.shiftKey && document.activeElement === first) {
            event.preventDefault();
            last.focus();
        } else if (!event.shiftKey && document.activeElement === last) {
            event.preventDefault();
            first.focus();
        }
    };

    container.addEventListener('keydown', onKeydown);
    const initial = container.querySelector('[autofocus]') || focusables()[0] || container;
    initial.focus();

    return () => {
        container.removeEventListener('keydown', onKeydown);
        if (previous && typeof previous.focus === 'function') previous.focus();
    };
}

/**
 * The school's accent colour (decision 78). The server only accepts colours that keep 4.5:1
 * contrast on white, so text and highlights in it stay readable. Null puts back Vidyamesh blue.
 * @param {?string} accent '#rrggbb'
 */
export function applyAccent(accent) {
    const root = document.documentElement;
    if (accent && /^#[0-9a-f]{6}$/i.test(accent)) root.style.setProperty('--vm-accent', accent);
    else root.style.removeProperty('--vm-accent');
}

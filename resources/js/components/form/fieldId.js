let counter = 0;

/** A unique id for a field, so its label, hint and error are tied to it for screen readers. */
export function nextFieldId(prefix = 'vm-field') {
    counter += 1;

    return `${prefix}-${counter}`;
}

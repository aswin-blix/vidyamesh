/** Helpers shared by the screens that show plans and what they allow (decision 73). */

/**
 * A feature's value as words: included or not for a flag, the number or "No limit" for a limit.
 * Storage is in gigabytes.
 */
export function featureValue(t, kind, value, key = null) {
    if (kind === 'flag') return value ? t('plans.included') : t('plans.notIncluded');
    if (value === null || value === undefined) return t('plans.noLimit');
    return key === 'storage_gb' ? t('plans.gigabytes', { count: value }) : String(value);
}

/** How much of a limit is used, in its own unit. */
export function usedValue(t, key, used) {
    if (used === null || used === undefined) return '—';
    return key === 'storage_gb' ? t('plans.gigabytes', { count: used }) : String(used);
}

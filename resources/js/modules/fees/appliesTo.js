/**
 * Says in words which students a fee structure applies to (decision 112):
 * "Class 9, Class 10 · Science · Tamil medium · new students · not RTE".
 */
export function describeAppliesTo(t, appliesTo) {
    const parts = [appliesTo.classes.map((c) => c.name).join(', ')];
    if (appliesTo.streams.length) parts.push(appliesTo.streams.map((s) => s.name).join(', '));
    if (appliesTo.mediums.length) parts.push(t('fees.structures.mediumOf', { mediums: appliesTo.mediums.map((m) => t(`sections.mediums.${m}`)).join(', ') }));
    if (appliesTo.admission !== 'all') parts.push(t(`fees.structures.admissions.${appliesTo.admission}`));
    if (appliesTo.rte !== 'all') parts.push(t(`fees.structures.rtes.${appliesTo.rte}`));

    return parts.join(' · ');
}

/** The form's value for a structure's `applies_to` as the API returns it. */
export function appliesToForm(appliesTo) {
    return {
        classes: appliesTo.classes.map((c) => c.id),
        streams: appliesTo.streams.map((s) => s.id),
        mediums: [...appliesTo.mediums],
        admission: appliesTo.admission,
        rte: appliesTo.rte,
    };
}

/** The badge class and label key for a structure's status. */
export function statusBadge(structure) {
    if (structure.archived) return { cls: 'text-bg-secondary', key: 'fees.structures.statuses.archived' };
    return {
        approved: { cls: 'text-bg-success', key: 'fees.structures.statuses.approved' },
        waiting: { cls: 'text-bg-warning', key: 'fees.structures.statuses.waiting' },
        draft: { cls: 'text-bg-light', key: 'fees.structures.statuses.draft' },
    }[structure.status];
}

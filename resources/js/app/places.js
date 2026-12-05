/** The name to show for a membership: the school, the organization, or the platform. */
export function placeName(membership, t) {
    if (membership.type === 'platform') return t('home.platform');
    return membership.school?.name || membership.organization?.name || '';
}

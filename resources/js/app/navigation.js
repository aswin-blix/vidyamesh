/**
 * The sidebar menu, built from the routes. A route appears when its meta has
 * `nav`, the person holds its `permission`, and its `feature` (if any) is on.
 *
 *   meta: { title: 'nav.access', nav: { icon: 'shield', order: 90 }, permission: 'access.role.view' }
 *
 * Each module adds its own routes; nobody edits a central menu list.
 */
export function menuItems(routes, session) {
    return routes
        .filter((route) => route.meta?.nav && route.name)
        .filter((route) => !route.meta.permission || session.can(route.meta.permission))
        .filter((route) => !route.meta.feature || session.feature(route.meta.feature))
        .map((route) => ({ name: route.name, title: route.meta.title, icon: route.meta.nav.icon, order: route.meta.nav.order ?? 50 }))
        .sort((a, b) => a.order - b.order);
}

/** Home › … › this page, following each route's meta.parent. */
export function breadcrumbs(router, route) {
    const trail = [];
    let current = route.matched.at(-1);
    const seen = new Set();

    while (current?.name && !seen.has(current.name)) {
        seen.add(current.name);
        trail.unshift({ name: current.name, title: current.meta.title });
        current = current.meta.parent ? router.getRoutes().find((r) => r.name === current.meta.parent) : null;
    }

    return trail;
}

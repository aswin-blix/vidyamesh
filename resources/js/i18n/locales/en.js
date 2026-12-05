export default {
    common: {
        language: 'Language',
        retry: 'Try again',
        loading: 'Loading…',
        backHome: 'Go to the home page',
    },
    status: {
        title: 'System status',
        intro: 'This page shows whether the Vidyamesh server and the services it depends on are working.',
        overall: {
            ok: 'All services are working',
            degraded: 'Some services are not working',
        },
        service: 'Service',
        state: 'State',
        services: {
            database: 'Database',
            redis: 'Cache and queues',
        },
        states: {
            ok: 'Working',
            failed: 'Not working',
        },
        checkedAt: 'Checked at {time}',
        unreachable: 'The server could not be reached. Check that it is running, then try again.',
    },
    notFound: {
        title: 'Page not found',
        text: 'The address may be wrong, or the page may have moved.',
    },
};

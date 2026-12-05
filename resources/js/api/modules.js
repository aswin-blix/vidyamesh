import client from './client';

/** Which modules, and parts of modules, this school uses (decision 80). */
export async function fetchModules() {
    return (await client.get('/school/modules')).data.data;
}

/** What switching a module off would meet: modules that need it, blocks and warnings. */
export async function reviewModuleSwitchOff(key) {
    return (await client.get(`/school/modules/${key}/review`)).data.data;
}

/** @param {boolean} withRequirements the person agreed to switch on what it needs too */
export async function switchModuleOn(key, withRequirements = false) {
    return (await client.post(`/school/modules/${key}/on`, { with_requirements: withRequirements })).data.data;
}

export async function switchModuleOff(key, reason) {
    return (await client.post(`/school/modules/${key}/off`, { reason })).data.data;
}

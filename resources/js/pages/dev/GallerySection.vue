<template>
    <section :id="id" class="mb-5" :aria-labelledby="`${id}-title`">
        <h2 :id="`${id}-title`" class="h5 mb-1">{{ title }}</h2>
        <p class="small text-body-secondary mb-3"><code class="text-wrap">{{ usage }}</code></p>
        <slot />
    </section>
</template>

<script>
/** One block of the component gallery: a title, how to use it, and the live component. */
export default {
    name: 'GallerySection',
    props: {
        id: { type: String, required: true },
        title: { type: String, required: true },
        usage: { type: String, required: true },
    },
};
</script>

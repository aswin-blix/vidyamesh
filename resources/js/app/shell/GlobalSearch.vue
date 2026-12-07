<template>
    <div>
        <button type="button" class="btn btn-light btn-sm d-flex align-items-center gap-2" :aria-label="$t('search.open')" aria-keyshortcuts="Control+K Meta+K" @click="show">
            <AppIcon name="search" />
            <span class="d-none d-md-inline">{{ $t('search.button') }}</span>
            <kbd class="d-none d-md-inline small">{{ shortcut }}</kbd>
        </button>

        <AppModal :open="open" :title="$t('search.title')" @close="close">
            <label for="vm-search-input" class="visually-hidden">{{ $t('search.label') }}</label>
            <input
                id="vm-search-input"
                ref="input"
                v-model="term"
                type="search"
                class="form-control"
                role="combobox"
                autocomplete="off"
                aria-autocomplete="list"
                aria-controls="vm-search-results"
                :aria-expanded="hits.length > 0"
                :aria-activedescendant="active >= 0 ? `vm-search-hit-${active}` : undefined"
                :placeholder="$t('search.placeholder')"
                @input="searchSoon"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="choose(hits[active])"
            >
            <p class="visually-hidden" role="status" aria-live="polite">{{ status }}</p>

            <div id="vm-search-results" role="listbox" :aria-label="$t('search.results')" class="mt-3">
                <div v-for="group in groups" :key="group.source" role="group" :aria-labelledby="`vm-search-group-${group.source}`" class="mb-2">
                    <div :id="`vm-search-group-${group.source}`" class="small fw-semibold text-body-secondary mb-1">{{ $t(`search.sources.${group.source}`) }}</div>
                    <div
                        v-for="hit in group.hits"
                        :id="`vm-search-hit-${hit.index}`"
                        :key="`${group.source}-${hit.id}`"
                        role="option"
                        :aria-selected="hit.index === active"
                        class="vm-search-hit rounded px-2 py-1"
                        :class="{ 'bg-primary-subtle': hit.index === active }"
                        @mousemove="active = hit.index"
                        @click="choose(hit)"
                    >
                        <span class="d-block">{{ hit.title }}</span>
                        <small v-if="hit.subtitle" class="text-body-secondary">{{ hit.subtitle }}</small>
                    </div>
                </div>
            </div>
            <p v-if="searched && !hits.length && !loading" class="text-body-secondary mb-0 mt-3">{{ $t('search.nothing', { term: searched }) }}</p>
            <p v-else-if="!searched" class="small text-body-secondary mb-0 mt-3">{{ $t('search.hint', { kinds: kinds }) }}</p>
        </AppModal>
    </div>
</template>

<script>
import { searchSchool } from '@/api/search';
import AppModal from '@/components/layout/AppModal.vue';
import AppIcon from '@/components/ui/AppIcon.vue';
import { notifyError } from '@/utils/notify';

const MIN_LENGTH = 2;

/**
 * Search across the school (decision 99): Ctrl+K or ⌘K anywhere, or the button in the top bar.
 * Arrow keys move through what is found, Enter opens it. Only the kinds of record this person may
 * see are searched (`sources`, from me.search).
 */
export default {
    name: 'GlobalSearch',
    components: { AppIcon, AppModal },
    props: {
        sources: { type: Array, required: true },
    },
    data() {
        return { open: false, term: '', searched: '', groups: [], active: -1, loading: false, timer: null, sequence: 0 };
    },
    computed: {
        hits() {
            return this.groups.flatMap((g) => g.hits);
        },
        shortcut() {
            return /Mac|iPhone|iPad/.test(navigator.platform) ? '⌘K' : 'Ctrl K';
        },
        kinds() {
            return this.sources.map((s) => this.$t(`search.sources.${s}`)).join(', ');
        },
        status() {
            if (!this.searched || this.loading) return '';
            return this.$t('search.found', { count: this.hits.length });
        },
    },
    mounted() {
        window.addEventListener('keydown', this.onShortcut);
    },
    beforeUnmount() {
        window.removeEventListener('keydown', this.onShortcut);
        clearTimeout(this.timer);
    },
    methods: {
        onShortcut(event) {
            if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === 'k') {
                event.preventDefault();
                this.show();
            }
        },
        async show() {
            this.open = true;
            // After the dialog has taken focus for its own first control.
            await this.$nextTick();
            await this.$nextTick();
            this.$refs.input?.focus();
        },
        close() {
            this.open = false;
            this.term = '';
            this.searched = '';
            this.groups = [];
            this.active = -1;
        },
        searchSoon() {
            clearTimeout(this.timer);
            this.timer = setTimeout(this.run, 200);
        },
        async run() {
            const term = this.term.trim();
            if (term.length < MIN_LENGTH) {
                this.groups = [];
                this.searched = '';
                this.active = -1;
                return;
            }
            this.sequence += 1;
            const mine = this.sequence;
            this.loading = true;
            try {
                const groups = await searchSchool(term);
                // A slower answer to an earlier word is dropped.
                if (mine !== this.sequence) return;
                let index = 0;
                this.groups = groups.map((g) => ({ ...g, hits: g.hits.map((h) => ({ ...h, index: index++ })) }));
                this.searched = term;
                this.active = this.hits.length ? 0 : -1;
            } catch {
                if (mine === this.sequence) notifyError(this.$t('errors.generic'));
            } finally {
                if (mine === this.sequence) this.loading = false;
            }
        },
        move(step) {
            if (!this.hits.length) return;
            this.active = (this.active + step + this.hits.length) % this.hits.length;
            document.getElementById(`vm-search-hit-${this.active}`)?.scrollIntoView({ block: 'nearest' });
        },
        choose(hit) {
            if (!hit) return;
            this.close();
            this.$router.push({ name: hit.route.name, params: hit.route.params });
        },
    },
};
</script>

<style scoped>
.vm-search-hit {
    cursor: pointer;
}
</style>

<template>
    <AppModal :open="question !== null" :title="question?.title || ''" @close="answer(false)">
        <p class="mb-0">{{ question?.message }}</p>
        <template #footer>
            <button type="button" class="btn btn-outline-secondary btn-sm" @click="answer(false)">{{ $t('common.cancel') }}</button>
            <button type="button" class="btn btn-sm" :class="question?.danger ? 'btn-danger' : 'btn-primary'" autofocus @click="answer(true)">
                {{ question?.confirmLabel || $t('common.confirm') }}
            </button>
        </template>
    </AppModal>
</template>

<script>
import { mapActions, mapState } from 'pinia';
import AppModal from '@/components/layout/AppModal.vue';
import { useUiStore } from '@/stores/ui';

/** The one confirm dialog of the app, mounted once in App.vue. Opened with confirmAction(). */
export default {
    name: 'ConfirmDialog',
    components: { AppModal },
    computed: {
        ...mapState(useUiStore, { question: 'confirmation' }),
    },
    methods: {
        ...mapActions(useUiStore, ['answer']),
    },
};
</script>

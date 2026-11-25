<script setup>
import { ref } from 'vue'
import { ArrowRight } from '@lucide/vue'

const props = defineProps({
    video: { type: Object, required: true },
    disabled: Boolean,
    compact: Boolean,
})
defineEmits(['publish'])

const showInShorts = ref(props.video.showInShorts === true)
</script>

<template>
    <div class="publication-format">
        <label v-if="video.canShowInShorts">
            <input v-model="showInShorts" type="checkbox" :disabled="disabled" />
            Show in Shorts
        </label>
        <button type="button" class="button" :class="compact ? 'button-outline compact' : 'button-light'"
            :disabled="disabled" @click="$emit('publish', video.canShowInShorts === true && showInShorts)">
            Publish <ArrowRight v-if="!compact" :size="16" />
        </button>
    </div>
</template>

<style scoped>
.publication-format { display: flex; flex-wrap: wrap; align-items: center; gap: 12px; }
.publication-format label { display: inline-flex; align-items: center; gap: 6px; font-size: .875rem; }
.publication-format input { width: 1rem; height: 1rem; margin: 0; }
</style>

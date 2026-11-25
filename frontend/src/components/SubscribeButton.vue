<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { Check, Plus, UsersRound } from '@lucide/vue'
import { request, friendlyError } from '../api.js'
import { session } from '../state.js'

const props = defineProps({ authorId: { type: Number, required: true }, redirect: { type: String, required: true }, iconOnly: Boolean })
const emit = defineEmits(['change'])
const subscribed = ref(false)
const friends = ref(false)
const known = ref(false)
const retryKey = ref(0)
const loading = ref(true)
const busy = ref(false)
const error = ref('')
let generation = 0

watch(() => [props.authorId, session.user?.id, retryKey.value], async (_, __, onCleanup) => {
    const version = ++generation
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    subscribed.value = false
    friends.value = false
    known.value = false
    loading.value = true
    busy.value = false
    error.value = ''
    if (!session.user || session.user.id === props.authorId) { loading.value = false; return }
    try {
        const result = await request(`/api/users/${props.authorId}/subscription`, { signal: controller.signal })
        if (version === generation) { subscribed.value = result.subscribed; friends.value = result.friends; known.value = true }
    } catch (caught) {
        if (version === generation && caught.name !== 'AbortError') error.value = 'Could not load your subscription.'
    } finally { if (version === generation) loading.value = false }
}, { immediate: true })
onBeforeUnmount(() => { generation++ })

async function toggle() {
    if (busy.value || loading.value || !known.value || !session.user) return
    const version = generation
    const previous = subscribed.value
    busy.value = true
    error.value = ''
    try {
        const result = await request(`/api/users/${props.authorId}/subscription`, { method: previous ? 'DELETE' : 'PUT', token: session.user.subscriptionCsrfToken })
        if (version !== generation) return
        subscribed.value = result.subscribed
        friends.value = result.friends
        if (previous !== result.subscribed) emit('change', result.subscribed ? 1 : -1)
    } catch (caught) { if (version === generation) error.value = friendlyError(caught) }
    finally { if (version === generation) busy.value = false }
}
</script>

<template>
    <div v-if="session.user?.id !== authorId" class="subscribe-control" :class="{ 'subscribe-icon-only': iconOnly }">
        <button v-if="session.user" class="button button-outline compact" :disabled="busy || loading || !known" :aria-pressed="subscribed" :aria-label="subscribed ? 'Unsubscribe' : 'Subscribe'" :title="subscribed ? 'Unsubscribe' : 'Subscribe'" @click="toggle"><UsersRound v-if="friends" :size="16" /><Check v-else-if="subscribed" :size="16" /><Plus v-else :size="16" /><span v-if="!iconOnly">{{ friends ? 'Friends' : subscribed ? 'Subscribed' : 'Subscribe' }}</span></button>
        <RouterLink v-else-if="!session.loading" class="button button-outline compact" aria-label="Log in to subscribe" title="Subscribe" :to="{ name: 'login', query: { redirect } }"><Plus :size="16" /><span v-if="!iconOnly">Subscribe</span></RouterLink>
        <p v-if="error" class="form-error" role="alert">{{ error }} <button class="text-action" :disabled="busy || loading" @click="retryKey++">Try again</button></p>
    </div>
</template>

<style scoped>
.subscribe-icon-only { position: relative; flex: none; }
.subscribe-icon-only .form-error { position: absolute; bottom: 100%; right: 0; width: max-content; max-width: 220px; }
</style>

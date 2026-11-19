<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { UserRound } from '@lucide/vue'
import { request } from '../api.js'
import { session } from '../state.js'
import SubscribeButton from '../components/SubscribeButton.vue'

const items = ref([])
const nextBefore = ref(null)
const loading = ref(false)
const error = ref('')
let generation = 0
let controller

async function load(more = false) {
    if (!session.user || loading.value) return
    const version = generation
    controller = new AbortController()
    loading.value = true
    error.value = ''
    try {
        const page = await request(`/api/me/friends${more && nextBefore.value ? `?before=${nextBefore.value}` : ''}`, { signal: controller.signal })
        if (version !== generation) return
        items.value = more ? [...items.value, ...page.items] : page.items
        nextBefore.value = page.nextBefore
    } catch (caught) { if (version === generation && caught.name !== 'AbortError') error.value = 'Could not load friends. Please try again.' }
    finally { if (version === generation) loading.value = false }
}

watch(() => session.user?.id, (_, __, onCleanup) => {
    generation++
    controller?.abort()
    items.value = []
    nextBefore.value = null
    loading.value = false
    error.value = ''
    onCleanup(() => controller?.abort())
    void load()
}, { immediate: true })
onBeforeUnmount(() => { generation++ })
</script>

<template>
    <section class="friends-page">
        <span class="eyebrow muted">MUTUAL CONNECTIONS</span>
        <h1>Friends<span class="heading-dot">.</span></h1>
        <p>When you follow each other, you're friends.</p>
        <RouterLink v-if="!session.user && !session.loading" class="button button-light" :to="{ name: 'login', query: { redirect: '/friends' } }">Log in</RouterLink>
        <template v-else-if="session.user">
            <p v-if="error" class="form-error" role="alert">{{ error }} <button class="text-action" :disabled="loading" @click="load(!!items.length)">Try again</button></p>
            <p v-if="loading && !items.length" role="status">Loading friends...</p>
            <div v-else-if="!items.length && !error" class="empty-state"><h2>No friends yet</h2><p>Follow creators and connect when they follow you back.</p><RouterLink class="text-action" to="/search?type=creator">Find creators ↗</RouterLink></div>
            <div class="friend-list">
                <article v-for="friend in items" :key="friend.id" class="friend-card">
                    <RouterLink class="friend-profile" :to="`/users/${friend.id}`"><img v-if="friend.avatarUrl" :src="friend.avatarUrl" alt="" /><UserRound v-else :size="32" /><strong>{{ friend.displayName || 'Creator' }}</strong></RouterLink>
                    <SubscribeButton :author-id="friend.id" redirect="/friends" @change="items = items.filter(item => item.id !== friend.id)" />
                </article>
            </div>
            <div v-if="nextBefore" class="more-row"><button class="button button-outline" :disabled="loading" @click="load(true)">{{ loading ? 'Loading...' : 'Show more' }}</button></div>
        </template>
    </section>
</template>

<style scoped>
.friends-page { padding: 24px 0 64px; }
.friend-list { display: grid; gap: 16px; margin-top: 28px; }
.friend-card { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding: 20px; border: 1px solid #45413a; border-radius: 12px; }
.friend-profile { display: flex; align-items: center; gap: 16px; min-width: 0; overflow-wrap: anywhere; }
.friend-profile img { width: 48px; height: 48px; border-radius: 50%; object-fit: cover; }
</style>

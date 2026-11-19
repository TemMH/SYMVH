<script setup>
import { ref, watch } from 'vue'
import { request } from '../api.js'
import { session } from '../state.js'
import VideoCard from '../components/VideoCard.vue'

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
        const result = await request(`/api/me/feed${more && nextBefore.value ? `?before=${nextBefore.value}` : ''}`, { signal: controller.signal })
        if (version !== generation) return
        items.value = more ? [...items.value, ...result.items] : result.items
        nextBefore.value = result.nextBefore
    } catch (caught) { if (version === generation && caught.name !== 'AbortError') error.value = 'Could not load your feed. Please try again.' }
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
</script>

<template>
    <section class="subscription-feed">
        <span class="eyebrow muted">FROM CREATORS YOU FOLLOW</span>
        <h1>Subscriptions<span class="heading-dot">.</span></h1>
        <template v-if="!session.user && !session.loading"><p>Log in to see videos from your subscriptions.</p><RouterLink class="button button-light" :to="{ name: 'login', query: { redirect: '/subscriptions' } }">Log in</RouterLink></template>
        <template v-else>
            <p v-if="loading && !items.length" role="status">Loading your feed...</p>
            <p v-if="error" class="form-error" role="alert">{{ error }} <button class="text-action" :disabled="loading" @click="load(!!items.length)">Try again</button></p>
            <div v-if="!loading && !error && !items.length && session.user" class="empty-state"><h2>No videos yet</h2><p>Follow creators to see their published videos here.</p><RouterLink class="text-action" to="/search">Find creators ↗</RouterLink></div>
            <div class="video-grid"><VideoCard v-for="video in items" :key="video.id" :video="video" /></div>
            <div v-if="nextBefore" class="more-row"><button class="button button-outline" :disabled="loading" @click="load(true)">{{ loading ? 'Loading...' : 'Show more' }}</button></div>
        </template>
    </section>
</template>

<style scoped>
.subscription-feed { padding: 24px 0 64px; }
.subscription-feed h1 { margin-bottom: 32px; }
</style>

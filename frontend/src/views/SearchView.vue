<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { request } from '../api.js'
import VideoCard from '../components/VideoCard.vue'

const route = useRoute()
const router = useRouter()
const query = ref('')
const type = ref('video')
const items = ref([])
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
const error = ref('')
const retryKey = ref(0)
const waiting = ref(false)
const input = ref(null)
let timer
let activeController
const queryLength = () => [...query.value.trim()].length

watch(query, () => {
    clearTimeout(timer)
    if (query.value.trim() === (route.query.q ?? '')) {
        waiting.value = false
        if (activeController?.signal.aborted && queryLength() >= 3) retryKey.value++
        return
    }
    activeController?.abort()
    items.value = []
    hasMore.value = false
    error.value = ''
    loading.value = false
    waiting.value = queryLength() >= 3
    if (!waiting.value) return
    timer = setTimeout(() => {
        void router.replace({ name: 'search', query: { q: query.value.trim(), type: type.value } })
    }, 300)
})

onMounted(() => input.value?.focus())
onBeforeUnmount(() => { clearTimeout(timer); activeController?.abort() })

function submit() {
    clearTimeout(timer)
    const text = query.value.trim()
    if (queryLength() < 3) return
    if (route.query.q === text && (route.query.type ?? 'video') === type.value && page.value === 1) retryKey.value++
    else router.push({ name: 'search', query: { q: text, type: type.value } })
}

watch(() => [route.query.q, route.query.type, route.query.page, retryKey.value], async (_, __, onCleanup) => {
    clearTimeout(timer)
    waiting.value = false
    const routeText = typeof route.query.q === 'string' ? route.query.q : ''
    if (query.value.trim() !== routeText) query.value = routeText
    type.value = route.query.type === 'creator' ? 'creator' : 'video'
    page.value = Number(route.query.page) || 1
    items.value = []
    error.value = ''
    hasMore.value = false
    loading.value = false
    if (queryLength() < 3) return
    const controller = new AbortController()
    activeController = controller
    onCleanup(() => controller.abort())
    loading.value = true
    try {
        const result = await request(`/api/search?${new URLSearchParams({ q: query.value, type: type.value, page: String(page.value) })}`, { signal: controller.signal })
        if (!controller.signal.aborted) { items.value = result.items; hasMore.value = result.hasMore }
    } catch (caught) {
        if (!controller.signal.aborted && caught.name !== 'AbortError') error.value = caught.status === 503 ? 'Search is temporarily unavailable. Please try again later.' : 'Could not search. Check your query and try again.'
    } finally {
        if (!controller.signal.aborted) loading.value = false
    }
}, { immediate: true })

function goPage(number) { router.push({ name: 'search', query: { q: route.query.q, type: type.value, page: number } }) }
</script>

<template>
    <section class="search-page">
        <h1>Search<span class="heading-dot">.</span></h1>
        <form class="search-form" @submit.prevent="submit"><label class="visually-hidden" for="search-query">Search videos and creators</label><input id="search-query" ref="input" v-model="query" maxlength="200" required placeholder="Search videos and creators" aria-describedby="search-hint"><button class="button button-light" :disabled="queryLength() < 3">Search</button></form>
        <p id="search-hint" class="form-help">Enter at least 3 characters. Results update as you type.</p>
        <nav class="studio-nav" aria-label="Search results type"><RouterLink :class="{ selected: type === 'video' }" :to="{ name: 'search', query: { q: query.trim(), type: 'video' } }">Videos</RouterLink><RouterLink :class="{ selected: type === 'creator' }" :to="{ name: 'search', query: { q: query.trim(), type: 'creator' } }">Creators</RouterLink></nav>
        <p v-if="loading || waiting" role="status">Searching...</p>
        <p v-else-if="error" role="alert">{{ error }}</p>
        <p v-else-if="queryLength() < 3">Enter at least 3 characters to search.</p>
        <p v-else-if="!items.length">No results on this page.</p>
        <div v-else-if="type === 'video'" class="video-grid"><VideoCard v-for="video in items" :key="video.id" :video="video" /></div>
        <div v-else class="creator-results"><RouterLink v-for="creator in items" :key="creator.id" :to="`/users/${creator.id}`">{{ creator.displayName }}</RouterLink></div>
        <div v-if="queryLength() >= 3 && !waiting && !loading && !error" class="result-actions"><button class="button button-outline" :disabled="page <= 1" @click="goPage(page - 1)">Previous</button><span>Page {{ page }}</span><button class="button button-outline" :disabled="!hasMore" @click="goPage(page + 1)">Next</button></div>
    </section>
</template>

<style scoped>
.search-page { padding: 24px 0 64px; }
.search-form { display: flex; gap: 12px; margin: 24px 0; }
.search-form input { min-width: 0; }
.creator-results { display: grid; gap: 16px; }
.creator-results a { padding: 20px; border: 1px solid #45413a; border-radius: 10px; }
</style>

<script setup>
import { ref, watch } from 'vue'
import { ArrowRight, Clapperboard } from '@lucide/vue'
import { request } from '../api.js'
import VideoCard from './VideoCard.vue'

const props = defineProps({ authorId: { type: Number, required: true } })
const videos = ref([])
const nextBefore = ref(null)
const loading = ref(false)
const error = ref(false)
let requestNumber = 0

async function load(reset = false) {
    const current = ++requestNumber
    if (reset) {
        videos.value = []
        nextBefore.value = null
    }
    loading.value = true
    error.value = false
    const params = new URLSearchParams({ author: String(props.authorId), limit: '12' })
    if (!reset && nextBefore.value !== null) params.set('before', String(nextBefore.value))
    try {
        const page = await request(`/api/catalog/videos?${params}`)
        if (current !== requestNumber) return
        videos.value = reset ? page.items : [...videos.value, ...page.items]
        nextBefore.value = page.nextBefore
    } catch {
        if (current === requestNumber) error.value = true
    } finally {
        if (current === requestNumber) loading.value = false
    }
}

watch(() => props.authorId, () => load(true), { immediate: true })
</script>

<template>
    <section class="profile-videos" aria-labelledby="author-videos-heading">
        <div class="section-heading">
            <div>
                <span class="eyebrow muted">SHARED STORIES</span>
                <h2 id="author-videos-heading">Videos<span class="heading-dot">.</span></h2>
            </div>
        </div>
        <div v-if="loading && !videos.length" class="empty-state" role="status">Loading videos...</div>
        <div v-else-if="error && !videos.length" class="empty-state" role="alert">
            <p>Could not load videos.</p>
            <button class="text-action" @click="load(true)">Try again ↗</button>
        </div>
        <div v-else-if="!videos.length" class="empty-state">
            <span class="empty-icon"><Clapperboard :size="23" /></span>
            <h3>No videos yet</h3>
            <p>This creator has not published any videos.</p>
        </div>
        <template v-else>
            <div class="video-grid"><VideoCard v-for="video in videos" :key="video.id" :video="video" /></div>
            <p v-if="error" class="inline-error" role="status">Could not load more videos. Please try again.</p>
            <div v-if="nextBefore !== null" class="more-row">
                <button class="button button-outline" :disabled="loading" @click="load(false)">
                    {{ loading ? 'Loading...' : 'Show more' }} <ArrowRight :size="16" />
                </button>
            </div>
        </template>
    </section>
</template>

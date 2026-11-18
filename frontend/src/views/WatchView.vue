<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft, UserRound } from '@lucide/vue'
import { request } from '../api.js'
import { openVideo, player } from '../state.js'
import VideoEngagement from '../components/VideoEngagement.vue'
import SubscribeButton from '../components/SubscribeButton.vue'

const route = useRoute()
const video = ref(null)
const loading = ref(true)
const error = ref(false)
let currentRequest = 0

watch(
    () => route.params.id,
    async (id) => {
        const current = ++currentRequest
        video.value = null
        loading.value = true
        error.value = false
        try {
            const data = await request(`/api/catalog/videos/${encodeURIComponent(id)}`)
            if (current !== currentRequest) return
            video.value = data
            openVideo(data)
        } catch {
            if (current === currentRequest) error.value = true
        } finally {
            if (current === currentRequest) loading.value = false
        }
    },
    { immediate: true },
)

</script>

<template>
    <div class="watch-view">
        <RouterLink class="back-link" to="/"><ArrowLeft :size="16" /> All videos</RouterLink>
        <div v-if="loading" class="empty-state"><p>Loading videos...</p></div>
        <div v-else-if="error" class="empty-state">
            <h2>Video not found</h2>
            <p>It may have been unpublished or the link may have expired.</p>
            <RouterLink class="text-action" to="/">Back to the catalog ↗</RouterLink>
        </div>
        <template v-else-if="video">
            <div class="watch-heading">
                <div>
                    <span class="eyebrow muted">NOW ON K-PAC</span>
                    <h1>{{ video.title }}</h1>
                </div>
                <span class="watch-index">VIDEO / {{ String(video.id).padStart(3, '0') }}</span>
            </div>
            <p class="video-views">{{ player.video?.id === video.id ? player.video.viewCount : video.viewCount }} views</p>
            <div class="author-bar">
                <span class="avatar-large"><UserRound :size="22" /></span>
                <RouterLink class="author-details" :to="`/users/${video.author.id}`">
                    <span>CREATOR</span><strong>{{ video.author.displayName || 'Creator' }}</strong>
                </RouterLink>
                <SubscribeButton :author-id="video.author.id" :redirect="route.fullPath" />
            </div>
            <div class="description">
                <span class="eyebrow muted">ABOUT THIS VIDEO</span>
                <p>{{ video.description || 'The creator has not added a description yet.' }}</p>
            </div>
            <VideoEngagement :video-id="video.id" :author-id="video.author.id" :redirect="route.fullPath" />
        </template>
    </div>
</template>

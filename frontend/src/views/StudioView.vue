<script setup>
import { ref, watch } from 'vue'
import { ArrowRight, Film, UsersRound, CircleAlert, UploadCloud } from '@lucide/vue'
import { request } from '../api.js'
import { features, session } from '../state.js'

const overview = ref(null)
const loading = ref(false)
const error = ref(false)

watch(() => session.user?.id, async (id, _, onCleanup) => {
    overview.value = null
    error.value = false
    if (!id) { loading.value = false; return }
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    loading.value = true
    try {
        overview.value = await request('/api/me/studio', { signal: controller.signal })
    } catch (caught) {
        if (caught.name !== 'AbortError') error.value = true
    } finally {
        if (!controller.signal.aborted) loading.value = false
    }
}, { immediate: true })
</script>

<template>
    <div class="studio-page">
        <div class="studio-heading">
            <div><span class="eyebrow muted">YOUR CREATOR SPACE</span><h1>Creator studio<span class="heading-dot">.</span></h1><p>See your channel at a glance and manage your videos.</p></div>
            <RouterLink v-if="session.user && features.videoUploadsEnabled" class="button button-light" to="/upload"><UploadCloud :size="17" /> Upload video</RouterLink>
        </div>
        <div v-if="session.loading" class="empty-state">Checking your session...</div>
        <div v-else-if="!session.user" class="empty-state"><h2>Log in to open your studio</h2><RouterLink class="text-action" :to="{ name: 'login', query: { redirect: '/studio' } }">Log in ↗</RouterLink></div>
        <template v-else>
            <nav class="studio-nav" aria-label="Studio navigation"><RouterLink class="selected" :to="{ name: 'studio' }">Overview</RouterLink><RouterLink :to="{ name: 'my-videos' }">Videos</RouterLink></nav>
            <div v-if="loading" class="empty-state" role="status">Loading overview...</div>
            <div v-else-if="error" class="empty-state" role="alert">Could not load the overview. Please refresh the page.</div>
            <template v-else-if="overview">
                <div class="studio-section-title"><div><span class="eyebrow muted">YOUR CHANNEL</span><h2>Overview<span class="heading-dot">.</span></h2></div><span>ALL TIME</span></div>
                <div class="studio-metrics">
                    <div class="studio-metric"><span><Film :size="17" /> Total uploads</span><strong>{{ overview.videoCount }}</strong><small>All uploaded videos</small></div>
                    <div class="studio-metric"><span><Film :size="17" /> Published</span><strong>{{ overview.publishedCount }}</strong><small>Visible in your profile</small></div>
                    <div class="studio-metric"><span><Film :size="17" /> Views</span><strong>{{ overview.viewCount }}</strong><small>Across your videos</small></div>
                    <div class="studio-metric"><span><UsersRound :size="17" /> Subscribers</span><strong>{{ overview.subscriberCount }}</strong><small>People following your channel</small></div>
                    <div class="studio-metric"><span><CircleAlert :size="17" /> Need attention</span><strong>{{ overview.failedCount }}</strong><small>Failed or invalid uploads</small></div>
                </div>
                <RouterLink class="studio-videos-link" :to="{ name: 'my-videos' }"><span><strong>Your videos</strong><small>Check processing, publish or unpublish.</small></span><ArrowRight :size="20" /></RouterLink>
            </template>
        </template>
    </div>
</template>

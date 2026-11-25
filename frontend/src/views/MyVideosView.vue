<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { ArrowRight, Film, RefreshCw } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { features, session } from '../state.js'
import PublishVideoButton from '../components/PublishVideoButton.vue'

const videos = ref([])
const nextBefore = ref(null)
const loading = ref(false)
const loadError = ref(false)
const actionError = ref('')
const busyId = ref(null)
const editingId = ref(null)
const editTitle = ref('')
const editDescription = ref('')
const editCategory = ref('')
let requestNumber = 0
const labels = { queued: 'Queued', processing: 'Processing', validated: 'Awaiting processing', ready: 'Ready', invalid: 'Invalid video', failed: 'Processing failed' }

async function load(reset = false) {
    if (!session.user || loading.value) return
    const current = ++requestNumber
    const userId = session.user.id
    loading.value = true
    loadError.value = false
    const params = new URLSearchParams({ limit: '12' })
    if (!reset && nextBefore.value !== null) params.set('before', String(nextBefore.value))
    try {
        const result = await request(`/api/me/videos?${params}`)
        if (current !== requestNumber || session.user?.id !== userId) return
        videos.value = reset ? result.items : [...videos.value, ...result.items]
        nextBefore.value = result.nextBefore
    } catch {
        if (current === requestNumber) loadError.value = true
    } finally {
        if (current === requestNumber) loading.value = false
    }
}

watch(() => session.user?.id, (id) => {
    requestNumber++
    videos.value = []
    nextBefore.value = null
    loading.value = false
    loadError.value = false
    actionError.value = ''
    editingId.value = null
    if (id) load(true)
}, { immediate: true })
onBeforeUnmount(() => { requestNumber++ })

function edit(video) {
    editingId.value = video.id
    editTitle.value = video.title
    editDescription.value = video.description || ''
    editCategory.value = video.category || ''
    actionError.value = ''
}

async function saveDetails(video) {
    if (!session.user || busyId.value !== null) return
    const title = editTitle.value.trim()
    if (!title) { actionError.value = 'Please enter a video title.'; return }
    const userId = session.user.id
    busyId.value = video.id
    actionError.value = ''
    try {
        const result = await request(`/api/videos/${video.id}`, {
            method: 'PATCH', token: session.user.videoCsrfToken,
            body: { title, description: editDescription.value, category: editCategory.value || null },
        })
        if (session.user?.id !== userId) return
        const current = videos.value.find(item => item.id === video.id)
        if (current) Object.assign(current, result)
        editingId.value = null
    } catch (error) {
        if (session.user?.id === userId) actionError.value = friendlyError(error)
    } finally {
        busyId.value = null
    }
}

async function perform(video, action, showInShorts) {
    if (!session.user || busyId.value !== null) return
    const userId = session.user.id
    busyId.value = video.id
    actionError.value = ''
    try {
        const method = action === 'withdraw' ? 'DELETE' : 'POST'
        const endpoint = action === 'retry' ? 'retry' : 'publication'
        const result = await request(`/api/videos/${video.id}/${endpoint}`, {
            method, token: session.user.videoCsrfToken, body: action === 'publish' ? { showInShorts } : undefined,
        })
        if (session.user?.id !== userId) return
        const current = videos.value.find(item => item.id === video.id)
        if (current) Object.assign(current, result)
    } catch (error) {
        if (session.user?.id === userId) actionError.value = action === 'publish' && error.status === 422 ? error.message : friendlyError(error)
    } finally {
        busyId.value = null
    }
}
</script>

<template>
    <div class="my-videos-page">
        <div class="my-videos-heading">
            <div><span class="eyebrow muted">CREATOR STUDIO</span><h1>My videos<span class="heading-dot">.</span></h1><p>Manage your uploads and publication status.</p></div>
            <RouterLink v-if="features.videoUploadsEnabled" class="button button-light" to="/upload">Upload video <ArrowRight :size="16" /></RouterLink>
        </div>
        <div v-if="session.loading" class="empty-state">Checking your session...</div>
        <div v-else-if="!session.user" class="empty-state">
            <h2>Log in to manage your videos</h2>
            <RouterLink class="text-action" :to="{ name: 'login', query: { redirect: '/studio/videos' } }">Log in ↗</RouterLink>
        </div>
        <template v-else>
            <nav class="studio-nav" aria-label="Studio navigation"><RouterLink :to="{ name: 'studio' }">Overview</RouterLink><RouterLink class="selected" :to="{ name: 'my-videos' }">Videos</RouterLink></nav>
            <div class="my-videos-toolbar"><button class="button button-outline compact" :disabled="loading" @click="load(true)"><RefreshCw :size="15" /> Refresh status</button></div>
            <p v-if="actionError" class="form-error" role="alert">{{ actionError }}</p>
            <div v-if="loading && !videos.length" class="empty-state" role="status">Loading videos...</div>
            <div v-else-if="loadError && !videos.length" class="empty-state"><p>Could not load your videos.</p><button class="text-action" @click="load(true)">Try again ↗</button></div>
            <div v-else-if="!videos.length" class="empty-state"><Film :size="24" /><h2>No videos yet</h2><p>Your uploads will appear here.</p></div>
            <template v-else>
                <div class="my-videos-list">
                    <article v-for="video in videos" :key="video.id" class="my-video" :class="{ 'my-video-editing': editingId === video.id }">
                        <div class="my-video-info"><span class="my-video-icon"><Film :size="23" /></span><div><h2>{{ video.title }}</h2><p>{{ labels[video.status] || video.status }} · {{ video.isPublic ? 'Public' : 'Not published' }}</p></div></div>
                        <div class="my-video-actions">
                            <button class="button button-outline compact" :disabled="busyId !== null" @click="edit(video)">Edit details</button>
                            <RouterLink v-if="video.isPublic" class="button button-outline compact" :to="`/video/${video.id}`">View</RouterLink>
                            <button v-if="video.isPublic && video.status === 'ready'" class="button button-outline compact" :disabled="busyId !== null" @click="perform(video, 'withdraw')">Unpublish</button>
                            <PublishVideoButton v-else-if="video.status === 'ready'" :video="video" :disabled="busyId !== null" compact @publish="perform(video, 'publish', $event)" />
                            <button v-if="['invalid', 'failed', 'validated'].includes(video.status)" class="button button-outline compact" :disabled="busyId !== null" @click="perform(video, 'retry')">Retry processing</button>
                        </div>
                        <form v-if="editingId === video.id" class="profile-form video-edit-form" @submit.prevent="saveDetails(video)">
                            <label>Title<input v-model="editTitle" maxlength="120" required /></label>
                            <label>Description<textarea v-model="editDescription" maxlength="5000" rows="5"></textarea></label>
                            <label>Category<select v-model="editCategory"><option value="">No category</option><option value="sport">Sports</option><option value="games">Gaming</option><option value="economy">Economy</option><option value="transport">Transport</option></select></label>
                            <div class="profile-actions"><button class="button button-light compact" :disabled="busyId !== null">{{ busyId === video.id ? 'Saving...' : 'Save changes' }}</button><button type="button" class="button button-quiet compact" :disabled="busyId !== null" @click="editingId = null">Cancel</button></div>
                        </form>
                    </article>
                </div>
                <p v-if="loadError" class="form-error" role="alert">Could not load more videos. Please try again.</p>
                <div v-if="nextBefore !== null" class="more-row"><button class="button button-outline" :disabled="loading" @click="load(false)">{{ loading ? 'Loading...' : 'Show more' }}</button></div>
            </template>
        </template>
    </div>
</template>

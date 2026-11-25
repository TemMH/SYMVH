<script setup>
import { computed, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowRight, CheckCircle2, FileVideo, UploadCloud } from '@lucide/vue'
import { friendlyError, request, uploadVideo } from '../api.js'
import { features, session } from '../state.js'
import PublishVideoButton from '../components/PublishVideoButton.vue'

const title = ref('')
const description = ref('')
const category = ref('')
const file = ref(null)
const dragging = ref(false)
const busy = ref(false)
const progress = ref(0)
const error = ref('')
const video = ref(null)
let timer
let disposed = false
let generation = 0
const key = computed(() => (session.user ? `kadr:pending-video:${session.user.id}` : null))
const statusText = {
    queued: 'Queued for processing',
    processing: 'Processing your video',
    ready: 'Your video is ready to publish',
    invalid: 'Could not validate the video',
    failed: 'Video processing failed',
}

function remember(id) {
    try {
        if (key.value)
            id ? localStorage.setItem(key.value, String(id)) : localStorage.removeItem(key.value)
    } catch {
        /* The upload still works without local storage. */
    }
}

async function poll(id, version = generation) {
    try {
        const result = await request(`/api/videos/${id}`)
        if (disposed || version !== generation) return
        video.value = result
        if (['queued', 'processing'].includes(result.status))
            timer = setTimeout(() => poll(id, version), 3000)
    } catch (caught) {
        if (disposed || version !== generation) return
        if (caught.status === 404) remember(null)
        error.value = 'Could not update the video status. Please try again.'
    }
}

watch(
    () => features.videoUploadsEnabled ? session.user?.id : null,
    (userId) => {
        clearTimeout(timer)
        generation++
        video.value = null
        if (!userId) return
        try {
            const saved = localStorage.getItem(`kadr:pending-video:${userId}`)
            if (saved && /^\d+$/.test(saved)) poll(saved)
        } catch {
            /* Local storage is optional. */
        }
    },
    { immediate: true },
)

onBeforeUnmount(() => {
    disposed = true
    clearTimeout(timer)
})

function selectFile(event) {
    file.value = event.target.files?.[0] || null
    event.target.value = ''
    error.value = ''
}

function dropFile(event) {
    dragging.value = false
    if (busy.value) return
    const files = event.dataTransfer?.files
    if (!files?.length) return
    if (files.length !== 1) {
        error.value = 'Please choose one video at a time.'
        return
    }
    file.value = files[0]
    error.value = ''
}

function leaveDropZone(event) {
    if (!event.currentTarget.contains(event.relatedTarget)) dragging.value = false
}

function refreshStatus() {
    error.value = ''
    poll(video.value.id)
}

async function submit() {
    error.value = ''
    if (!file.value || !session.user) return
    if (file.value.size > 500 * 1024 * 1024) {
        error.value = 'The video must be no larger than 500 MiB.'
        return
    }
    const body = new FormData()
    body.set('title', title.value.trim())
    body.set('description', description.value)
    if (category.value) body.set('category', category.value)
    body.set('video', file.value)
    const storageKey = key.value
    busy.value = true
    progress.value = 0
    try {
        const result = await uploadVideo(body, session.user.videoCsrfToken, (value) => {
            progress.value = value
        })
        try {
            if (storageKey) localStorage.setItem(storageKey, String(result.id))
        } catch {
            /* Local storage is optional. */
        }
        if (disposed) return
        video.value = result
        poll(result.id)
    } catch (caught) {
        if (!disposed) error.value = friendlyError(caught)
    } finally {
        if (!disposed) busy.value = false
    }
}

async function action(path, showInShorts) {
    if (!video.value || !session.user) return
    busy.value = true
    error.value = ''
    try {
        const result = await request(`/api/videos/${video.value.id}/${path}`, {
            method: 'POST',
            token: session.user.videoCsrfToken,
            body: path === 'publication' ? { showInShorts } : undefined,
        })
        if (path === 'publication') Object.assign(video.value, result)
        else {
            video.value = result
            poll(result.id)
        }
    } catch (caught) {
        error.value = path === 'publication' && caught.status === 422 ? caught.message : friendlyError(caught)
    } finally {
        busy.value = false
    }
}

function startNew() {
    clearTimeout(timer)
    generation++
    remember(null)
    video.value = null
    title.value = ''
    description.value = ''
    category.value = ''
    file.value = null
    error.value = ''
}
</script>

<template>
    <div class="upload-page">
        <div v-if="features.videoUploadsEnabled" class="upload-title">
            <div>
                <span class="eyebrow muted">YOUR STORIES ON K-PAC</span>
                <h1>Create a post<span class="heading-dot">.</span></h1>
                <p>Share what matters to you.</p>
            </div>
            <span class="upload-step">01 — VIDEO</span>
        </div>
        <div v-if="features.loading || session.loading" class="empty-state">Loading...</div>
        <div v-else-if="!features.videoUploadsEnabled" class="empty-state upload-empty">
            <h1>Video uploads are unavailable</h1>
            <RouterLink class="button button-light" to="/">Browse videos <ArrowRight :size="16" /></RouterLink>
        </div>
        <div v-else-if="!session.user" class="empty-state upload-empty">
            <span class="empty-icon"><FileVideo :size="24" /></span>
            <h3>Log in first</h3>
            <p>You need an account to upload and manage videos.</p>
            <RouterLink
                class="button button-light"
                :to="{ name: 'login', query: { redirect: '/upload' } }"
                >Log in <ArrowRight :size="16"
            /></RouterLink>
        </div>
        <div v-else-if="video" class="upload-result">
            <span class="result-icon"><CheckCircle2 :size="25" /></span
            ><span class="eyebrow muted">YOUR VIDEO</span>
            <h2>{{ video.title }}</h2>
            <p>{{ statusText[video.status] || video.status }}</p>
            <div v-if="['queued', 'processing'].includes(video.status)" class="status-progress">
                <span></span>
            </div>
            <p v-if="video.status === 'invalid'" class="form-help">
                Check the format and length of the original file. Videos must be 15 minutes or shorter.
            </p>
            <p v-if="video.isPublic" class="success-box">
                Your video is published and available in the catalog.
                <RouterLink v-if="video.showInShorts" to="/shorts">It also appears in Shorts.</RouterLink>
            </p>
            <p v-if="error" class="form-error" role="alert">{{ error }}</p>
            <div class="result-actions">
                <PublishVideoButton
                    v-if="video.status === 'ready' && !video.isPublic"
                    :key="video.id"
                    :video="video"
                    :disabled="busy"
                    @publish="action('publication', $event)"
                />
                <RouterLink
                    v-if="video.isPublic"
                    class="button button-light"
                    :to="`/video/${video.id}`"
                    >Open video <ArrowRight :size="16" /></RouterLink
                ><button
                    v-if="['failed', 'invalid', 'validated'].includes(video.status)"
                    class="button button-outline"
                    :disabled="busy"
                    @click="action('retry')"
                >
                    Retry processing</button
                ><button
                    v-if="error && ['queued', 'processing'].includes(video.status)"
                    class="button button-outline"
                    @click="refreshStatus"
                >
                    Refresh status</button
                ><button
                    v-if="!['queued', 'processing'].includes(video.status)"
                    class="button button-quiet"
                    @click="startNew"
                >
                    Upload another
                </button>
            </div>
        </div>
        <form v-else class="upload-form" @submit.prevent="submit">
            <div class="upload-form-top"><span>VIDEO DETAILS</span><span>01 / 02</span></div>
            <label
                >Video title <span class="required">*</span
                ><input
                    v-model="title"
                    maxlength="120"
                    placeholder="For example, a weekend in the mountains"
                    required
            /></label>
            <label
                >Description<textarea
                    v-model="description"
                    maxlength="5000"
                    rows="5"
                    placeholder="Tell us a little about your video"
                ></textarea>
            </label>
            <div class="upload-form-top file-heading">
                <span>VIDEO FILE</span><span>02 / 02</span>
            </div>
            <label
                class="drop-zone"
                :class="{ 'is-dragging': dragging }"
                @dragenter.prevent="dragging = !busy"
                @dragover.prevent
                @dragleave="leaveDropZone"
                @drop.prevent="dropFile"
                ><UploadCloud :size="29" /><strong>{{ file ? file.name : 'Drop a video here or click to choose' }}</strong
                ><span>MP4, WebM or MKV · up to 500 MiB · up to 15 minutes</span
                ><input
                    type="file"
                    accept="video/mp4,video/webm,video/x-matroska,.mkv"
                    :disabled="busy"
                    @change="selectFile"
            /></label>
            <label
                >Category<select v-model="category">
                    <option value="">No category</option>
                    <option value="sport">Sports</option>
                    <option value="games">Gaming</option>
                    <option value="economy">Economy</option>
                    <option value="transport">Transport</option>
                </select></label
            >
            <p v-if="error" class="form-error" role="alert">{{ error }}</p>
            <div v-if="busy" class="upload-progress" role="status">
                {{ progress < 100 ? `Uploading: ${progress}%` : 'Saving video...' }}
                <div class="progress-track"><span :style="{ width: `${progress}%` }"></span></div>
            </div>
            <div class="upload-submit">
                <span>Your video will become public after you confirm publication.</span
                ><button class="button button-light" :disabled="busy || !file">
                    {{ busy ? 'Loading...' : 'Upload video' }} <ArrowRight :size="16" />
                </button>
            </div>
        </form>
    </div>
</template>

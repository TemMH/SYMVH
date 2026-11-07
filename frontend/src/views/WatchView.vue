<script setup>
import { ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft, Check, Plus, UserRound } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { openVideo, session } from '../state.js'

const route = useRoute()
const video = ref(null)
const loading = ref(true)
const error = ref(false)
const subscribed = ref(false)
const subscriptionBusy = ref(false)
const subscriptionError = ref('')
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

watch(
    () => [video.value?.author.id, session.user?.id],
    async ([authorId, userId], _, onCleanup) => {
        subscribed.value = false
        subscriptionError.value = ''
        if (!authorId || !userId || authorId === userId) return
        const abort = new AbortController()
        onCleanup(() => abort.abort())
        try {
            const data = await request(`/api/users/${authorId}/subscription`, {
                signal: abort.signal,
            })
            subscribed.value = data.subscribed
        } catch (error) {
            if (error.name !== 'AbortError') subscriptionError.value = friendlyError(error)
        }
    },
    { immediate: true },
)

async function toggleSubscription() {
    if (!video.value || !session.user || subscriptionBusy.value) return
    subscriptionBusy.value = true
    subscriptionError.value = ''
    try {
        const data = await request(`/api/users/${video.value.author.id}/subscription`, {
            method: subscribed.value ? 'DELETE' : 'PUT',
            token: session.user.subscriptionCsrfToken,
        })
        subscribed.value = data.subscribed
    } catch (error) {
        subscriptionError.value = friendlyError(error)
    } finally {
        subscriptionBusy.value = false
    }
}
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
            <div class="author-bar">
                <span class="avatar-large"><UserRound :size="22" /></span>
                <RouterLink class="author-details" :to="`/users/${video.author.id}`">
                    <span>CREATOR</span><strong>{{ video.author.displayName || 'Creator' }}</strong>
                </RouterLink>
                <button
                    v-if="session.user && session.user.id !== video.author.id"
                    class="button button-outline compact"
                    :disabled="subscriptionBusy"
                    @click="toggleSubscription"
                >
                    <Check v-if="subscribed" :size="16" /><Plus v-else :size="16" />{{
                        subscribed ? 'Subscribed' : 'Subscribe'
                    }}
                </button>
                <RouterLink
                    v-else-if="!session.user && !session.loading"
                    class="button button-outline compact"
                    :to="{ name: 'login', query: { redirect: route.fullPath } }"
                    ><Plus :size="16" /> Subscribe</RouterLink
                >
            </div>
            <p v-if="subscriptionError" class="inline-error" role="status">
                {{ subscriptionError }}
            </p>
            <div class="description">
                <span class="eyebrow muted">ABOUT THIS VIDEO</span>
                <p>{{ video.description || 'The creator has not added a description yet.' }}</p>
            </div>
            <section class="comments-preview" aria-labelledby="comments-heading">
                <h2 id="comments-heading">Comments</h2>
                <template v-if="!session.user && !session.loading">
                    <div class="comments-blur" aria-hidden="true"><span></span><span></span><span></span></div>
                    <div class="comments-prompt">
                        <p>Comments are coming soon.</p>
                        <RouterLink class="button button-light compact" :to="{ name: 'login', query: { redirect: route.fullPath } }">Log in</RouterLink>
                    </div>
                </template>
                <p v-else-if="session.user" class="comments-notice">Comments are coming soon.</p>
            </section>
        </template>
    </div>
</template>

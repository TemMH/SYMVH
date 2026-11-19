<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { Flag, Heart, Send, Trash2 } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { session } from '../state.js'
import { reportCategories } from '../reportCategories.js'

const props = defineProps({ videoId: { type: Number, required: true }, authorId: { type: Number, required: true }, redirect: { type: String, required: true } })
const likes = ref({ count: 0, liked: false })
const comments = ref([])
const nextBefore = ref(null)
const body = ref('')
const error = ref('')
const commentsError = ref(false)
const commentsLoading = ref(false)
const likeBusy = ref(false)
const commentBusy = ref(false)
const reportDialog = ref(null)
const reportTarget = ref(null)
const reportReason = ref('')
const reportCategory = ref('')
const reportStep = ref(1)
const reportError = ref('')
const reportSuccess = ref('')
const reportBusy = ref(false)
let generation = 0

async function loadComments(reset = true) {
    const version = generation
    const id = props.videoId
    if (commentsLoading.value) return
    commentsLoading.value = true
    commentsError.value = false
    const suffix = !reset && nextBefore.value ? `?before=${nextBefore.value}` : ''
    try {
        const page = await request(`/api/catalog/videos/${id}/comments${suffix}`)
        if (version !== generation) return
        comments.value = reset ? page.items : [...comments.value, ...page.items]
        nextBefore.value = page.nextBefore
    } catch {
        if (version === generation) commentsError.value = true
    } finally {
        if (version === generation) commentsLoading.value = false
    }
}

watch(() => [props.videoId, session.user?.id], async (_, __, onCleanup) => {
    generation++
    const version = generation
    const abort = new AbortController()
    onCleanup(() => abort.abort())
    comments.value = []
    commentsLoading.value = false
    nextBefore.value = null
    error.value = ''
    reportSuccess.value = ''
    if (reportDialog.value?.open) reportDialog.value.close()
    likes.value = { count: 0, liked: false }
    loadComments()
    try {
        const result = await request(`/api/catalog/videos/${props.videoId}/likes`, { signal: abort.signal })
        if (version === generation) likes.value = result
    } catch (caught) {
        if (caught.name !== 'AbortError' && version === generation) error.value = 'Could not load likes.'
    }
}, { immediate: true })
onBeforeUnmount(() => { generation++ })

async function toggleLike() {
    if (!session.user || likeBusy.value) return
    const version = generation
    likeBusy.value = true
    error.value = ''
    try {
        const result = await request(`/api/catalog/videos/${props.videoId}/likes`, { method: likes.value.liked ? 'DELETE' : 'PUT', token: session.user.videoCsrfToken })
        if (version === generation) likes.value = result
    } catch (caught) { if (version === generation) error.value = friendlyError(caught) }
    finally { likeBusy.value = false }
}

async function postComment() {
    if (!session.user || commentBusy.value || commentsLoading.value || !body.value.trim()) return
    const version = generation
    commentBusy.value = true
    error.value = ''
    try {
        await request(`/api/catalog/videos/${props.videoId}/comments`, { method: 'POST', token: session.user.videoCsrfToken, body: { body: body.value } })
        if (version === generation) { body.value = ''; await loadComments() }
    } catch (caught) { if (version === generation) error.value = caught.status === 429 ? 'You are commenting too quickly. Please wait and try again.' : friendlyError(caught) }
    finally { commentBusy.value = false }
}

async function deleteComment(comment) {
    if (!session.user || commentBusy.value) return
    const version = generation
    commentBusy.value = true
    error.value = ''
    try {
        await request(`/api/catalog/videos/${props.videoId}/comments/${comment.id}`, { method: 'DELETE', token: session.user.videoCsrfToken })
        if (version === generation) comments.value = comments.value.filter(item => item.id !== comment.id)
    } catch (caught) { if (version === generation) error.value = friendlyError(caught) }
    finally { commentBusy.value = false }
}

function openReport(kind, commentId = null) {
    reportTarget.value = { kind, commentId }
    reportReason.value = ''
    reportCategory.value = ''
    reportStep.value = 1
    reportError.value = ''
    reportSuccess.value = ''
    reportDialog.value.showModal()
}

async function submitReport() {
    if (!session.user || reportBusy.value || !reportTarget.value || !reportCategory.value || reportStep.value !== 2) return
    const version = generation
    const target = reportTarget.value
    const path = target.kind === 'video' ? `/api/catalog/videos/${props.videoId}/reports` : `/api/catalog/videos/${props.videoId}/comments/${target.commentId}/reports`
    reportBusy.value = true
    reportError.value = ''
    try {
        const body = { category: reportCategory.value, reason: reportReason.value.trim() }
        await request(path, { method: 'POST', token: session.user.videoCsrfToken, body })
        if (version === generation) { reportDialog.value.close(); reportSuccess.value = 'Report sent.' }
    } catch (caught) {
        if (version === generation) reportError.value = caught.status === 409 ? 'You have already reported this item, or it is no longer available.' : friendlyError(caught)
    } finally { reportBusy.value = false }
}
</script>

<template>
    <div class="video-engagement">
        <button v-if="session.user" class="button button-outline compact" :disabled="likeBusy" :aria-pressed="likes.liked" @click="toggleLike"><Heart :size="16" :fill="likes.liked ? 'currentColor' : 'none'" /> {{ likes.count }} {{ likes.count === 1 ? 'Like' : 'Likes' }}</button>
        <RouterLink v-else-if="!session.loading" class="button button-outline compact" :to="{ name: 'login', query: { redirect } }"><Heart :size="16" /> {{ likes.count }} {{ likes.count === 1 ? 'Like' : 'Likes' }}</RouterLink>
        <button v-if="session.user && session.user.id !== authorId" class="button button-outline compact report-video-button" @click="openReport('video')"><Flag :size="16" /> Report video</button>
        <p v-if="reportSuccess" class="success-box" role="status">{{ reportSuccess }}</p>
        <p v-if="error" class="form-error" role="alert">{{ error }}</p>
        <section class="comments-section" aria-labelledby="comments-heading">
            <h2 id="comments-heading">Comments</h2>
            <form v-if="session.user" class="comment-form" @submit.prevent="postComment">
                <label class="comment-input"><span class="visually-hidden">Your comment</span><textarea v-model="body" maxlength="2000" rows="2" placeholder="Add a comment..." required></textarea></label>
                <button class="button button-light compact" :disabled="commentBusy || commentsLoading || !body.trim()"><Send :size="16" /> Post</button>
            </form>
            <p v-else-if="!session.loading" class="comments-login"><RouterLink class="text-action" :to="{ name: 'login', query: { redirect } }">Log in</RouterLink> to join the conversation.</p>
            <p v-if="commentsError" class="form-error" role="alert">Could not load comments. <button class="text-action" @click="loadComments(!comments.length)">Try again</button></p>
            <p v-if="commentsLoading && !comments.length" class="comments-notice">Loading comments...</p>
            <p v-else-if="!comments.length && !commentsError" class="comments-notice">No comments yet.</p>
            <div v-else class="comment-list">
                <article v-for="comment in comments" :key="comment.id" class="comment-item">
                    <div class="comment-meta"><RouterLink :to="`/users/${comment.author.id}`">{{ comment.author.displayName || 'Creator' }}</RouterLink><time :datetime="comment.createdAt">{{ new Date(comment.createdAt).toLocaleDateString() }}</time><button v-if="session.user && session.user.id !== comment.author.id" class="icon-button comment-report" aria-label="Report comment" title="Report comment" @click="openReport('comment', comment.id)"><Flag :size="16" /></button><button v-if="session.user && (session.user.id === comment.author.id || session.user.id === authorId)" class="icon-button comment-delete" :disabled="commentBusy" aria-label="Delete comment" title="Delete comment" @click="deleteComment(comment)"><Trash2 :size="16" /></button></div>
                    <p>{{ comment.body }}</p>
                </article>
            </div>
            <button v-if="nextBefore" class="button button-outline compact" :disabled="commentsLoading" @click="loadComments(false)">{{ commentsLoading ? 'Loading...' : 'Show more' }}</button>
        </section>
        <dialog ref="reportDialog" class="profile-dialog" aria-labelledby="report-heading" @click.self="!reportBusy && reportDialog.close()">
            <div class="profile-dialog-heading"><h2 id="report-heading">{{ reportStep === 1 ? 'Choose a reason for your report' : 'Would you like to add anything?' }}</h2><button type="button" class="icon-button" aria-label="Close" :disabled="reportBusy" @click="reportDialog.close()">✕</button></div>
            <form class="report-form" @submit.prevent="submitReport">
                <template v-if="reportStep === 1">
                    <p>It's okay if you choose the wrong reason. We'll review the content against all community guidelines.</p>
                    <fieldset class="report-categories" aria-label="Reason for reporting">
                        <label v-for="category in reportCategories" :key="category.value" class="report-category"><input v-model="reportCategory" type="radio" name="report-category" :value="category.value"><span>{{ category.label }}</span></label>
                    </fieldset>
                    <button type="button" class="button button-light compact" :disabled="!reportCategory" @click="reportStep = 2">Next</button>
                </template>
                <template v-else>
                    <p>Add information that will help us understand the issue. Please don't include personal information or questions.</p>
                    <label>Additional details (optional)<textarea v-model="reportReason" maxlength="500" rows="4" placeholder="Tell us more"></textarea></label>
                    <p v-if="reportError" class="form-error" role="alert">{{ reportError }}</p>
                    <div class="report-actions"><button type="button" class="button button-outline compact" :disabled="reportBusy" @click="reportStep = 1">Back</button><button class="button button-light compact" :disabled="reportBusy">{{ reportBusy ? 'Sending...' : 'Submit report' }}</button></div>
                </template>
            </form>
        </dialog>
    </div>
</template>

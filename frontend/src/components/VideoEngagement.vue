<script setup>
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue'
import { ArrowDownUp, Flag, Heart, MessageSquare, Send, Trash2 } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { session } from '../state.js'
import { reportCategories } from '../reportCategories.js'

const props = defineProps({ videoId: { type: Number, required: true }, authorId: { type: Number, required: true }, redirect: { type: String, required: true }, overlay: Boolean, preparedComments: Promise })
const commentsOpen = ref(false)
const commentsToggle = ref(null)
const commentsStream = ref(null)
const likes = ref({ count: 0, liked: false })
const comments = ref([])
const displayedComments = computed(() => props.overlay ? [...comments.value].reverse() : comments.value)
const oldestFirst = ref(false)
const nextCursor = ref(null)
const body = ref('')
const error = ref('')
const commentsError = ref(false)
const commentsLoading = ref(false)
const commentsLoaded = ref(false)
const pendingCommentId = ref(null)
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
let commentsGeneration = 0
let commentsSignal
let initialComments = props.preparedComments
let retryCommentsReset = true

async function loadComments(reset = true, prepared = null) {
    const version = commentsGeneration
    const id = props.videoId
    if (commentsLoading.value) return
    commentsLoading.value = true
    commentsError.value = false
    const ascending = oldestFirst.value
    const params = new URLSearchParams()
    if (ascending) params.set('sort', 'oldest')
    if (!reset && nextCursor.value) params.set(ascending ? 'after' : 'before', String(nextCursor.value))
    const suffix = params.size ? `?${params}` : ''
    try {
        const cached = prepared ? await prepared : null
        if (version !== commentsGeneration) return
        const page = cached ?? await request(`/api/catalog/videos/${id}/comments${suffix}`, { signal: commentsSignal })
        if (version !== commentsGeneration) return
        const stream = props.overlay && commentsOpen.value ? commentsStream.value : null
        const previousHeight = stream?.scrollHeight ?? 0
        comments.value = reset ? page.items : [...comments.value, ...page.items]
        if (page.items.some(comment => comment.id === pendingCommentId.value)) pendingCommentId.value = null
        nextCursor.value = ascending ? page.nextAfter : page.nextBefore
        commentsLoaded.value = true
        if (stream) {
            await nextTick()
            if (version === commentsGeneration && commentsOpen.value) {
                if (reset) scrollCommentsToBottom()
                else stream.scrollTop += stream.scrollHeight - previousHeight
            }
        }
    } catch {
        if (version === commentsGeneration) {
            retryCommentsReset = reset
            commentsError.value = true
        }
    } finally {
        if (version === commentsGeneration) commentsLoading.value = false
    }
}

watch(() => [props.videoId, oldestFirst.value], ([id], [previousId] = [], onCleanup) => {
    commentsGeneration++
    const abort = new AbortController()
    commentsSignal = abort.signal
    onCleanup(() => abort.abort())
    if (id !== previousId) comments.value = []
    pendingCommentId.value = null
    commentsLoading.value = false
    commentsLoaded.value = false
    nextCursor.value = null
    const prepared = initialComments
    initialComments = null
    void loadComments(true, prepared)
}, { immediate: true })

watch(() => [props.videoId, session.user?.id], async (_, __, onCleanup) => {
    generation++
    const version = generation
    const abort = new AbortController()
    onCleanup(() => abort.abort())
    error.value = ''
    reportSuccess.value = ''
    if (reportDialog.value?.open) reportDialog.value.close()
    likes.value = { count: 0, liked: false }
    try {
        const result = await request(`/api/catalog/videos/${props.videoId}/likes`, { signal: abort.signal })
        if (version === generation) likes.value = result
    } catch (caught) {
        if (caught.name !== 'AbortError' && version === generation) error.value = 'Could not load likes.'
    }
}, { immediate: true })
onBeforeUnmount(() => { generation++; commentsGeneration++ })

function setCommentsOpen(open) {
    commentsOpen.value = open
    if (open && !commentsLoaded.value) void loadComments()
    if (open && commentsLoaded.value) void nextTick(scrollCommentsToBottom)
}

function scrollCommentsToBottom() {
    const stream = commentsStream.value
    if (stream && commentsOpen.value) stream.scrollTop = stream.scrollHeight
}

function closeComments() {
    if (!props.overlay || reportDialog.value?.open) return
    setCommentsOpen(false)
    commentsToggle.value?.focus()
}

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
        const { comment } = await request(`/api/catalog/videos/${props.videoId}/comments`, { method: 'POST', token: session.user.videoCsrfToken, body: { body: body.value } })
        if (version !== generation) return

        body.value = ''
        if (!comment || !commentsLoaded.value) {
            await loadComments()
            return
        }
        if (oldestFirst.value && nextCursor.value) {
            pendingCommentId.value = comment.id
        } else {
            comments.value = oldestFirst.value ? [...comments.value, comment] : [comment, ...comments.value]
            commentsLoaded.value = true
            if (props.overlay && commentsOpen.value) {
                await nextTick()
                const stream = commentsStream.value
                if (stream) stream.scrollTop = oldestFirst.value ? 0 : stream.scrollHeight
            }
        }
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
    <div class="video-engagement" :class="{ 'video-engagement-overlay': overlay }">
        <div class="video-engagement-actions">
            <slot name="author" />
            <button v-if="session.user" class="button button-outline compact" :disabled="likeBusy" :aria-pressed="likes.liked" :aria-label="`${likes.liked ? 'Unlike' : 'Like'} video, ${likes.count} likes`" @click="toggleLike"><Heart :size="16" :fill="likes.liked ? 'currentColor' : 'none'" /> {{ likes.count }} <span v-if="!overlay">{{ likes.count === 1 ? 'Like' : 'Likes' }}</span></button>
            <RouterLink v-else-if="!session.loading" class="button button-outline compact" :aria-label="`Log in to like, ${likes.count} likes`" :to="{ name: 'login', query: { redirect } }"><Heart :size="16" /> {{ likes.count }} <span v-if="!overlay">{{ likes.count === 1 ? 'Like' : 'Likes' }}</span></RouterLink>
            <slot name="subscribe" />
            <button v-if="session.user && session.user.id !== authorId" class="button button-outline compact report-video-button" aria-label="Report video" title="Report video" @click="openReport('video')"><Flag :size="16" /><span v-if="!overlay">Report video</span></button>
            <template v-if="overlay">
                <div class="shorts-comments-stack">
                    <span v-for="layer in Math.min(comments.length, 5)" v-show="!commentsOpen" :key="layer"
                        class="shorts-comments-layer" :style="{ '--stack-layer': layer }" aria-hidden="true"></span>
                    <button ref="commentsToggle" class="button button-outline compact shorts-comments-toggle" type="button"
                        :aria-label="commentsOpen ? 'Hide comments' : 'Show comments'"
                        :title="commentsOpen ? 'Hide comments' : 'Show comments'"
                        :aria-expanded="commentsOpen" aria-controls="video-comments" @click="setCommentsOpen(!commentsOpen)">
                        <MessageSquare :size="17" aria-hidden="true" />
                    </button>
                </div>
            </template>
        </div>
        <slot name="title" />
        <p v-if="reportSuccess" class="success-box engagement-notice" role="status">{{ reportSuccess }}</p>
        <p v-if="error" class="form-error engagement-notice" role="alert">{{ error }}</p>
        <Transition name="shorts-comments" :css="overlay">
            <section id="video-comments" v-show="!overlay || commentsOpen" class="comments-section"
                :inert="overlay && !commentsOpen"
                :aria-labelledby="overlay ? undefined : 'comments-heading'" :aria-label="overlay ? 'Comments' : undefined"
                @keydown.esc="closeComments">
                <h2 v-if="!overlay" id="comments-heading">Comments</h2>
                <p v-if="pendingCommentId !== null" class="comments-notice comment-posted" role="status">Comment posted. It will appear on the last page.</p>
                <div v-if="!session.loading || session.user" class="comment-composer">
                    <button v-if="overlay" type="button" class="button button-outline compact shorts-comments-sort"
                        aria-label="Show oldest comments at the bottom" :aria-pressed="oldestFirst"
                        :title="oldestFirst ? 'Oldest at the bottom · switch to newest' : 'Newest at the bottom · switch to oldest'"
                        :disabled="commentsLoading || commentBusy"
                        @click="oldestFirst = !oldestFirst">
                        <ArrowDownUp :size="17" aria-hidden="true" />
                    </button>
                    <form v-if="session.user" class="comment-form" @submit.prevent="postComment">
                        <label class="comment-input"><span class="visually-hidden">Your comment</span><textarea v-model="body" maxlength="2000" :rows="overlay ? 1 : 2" placeholder="Add a comment..." required></textarea></label>
                        <button class="button button-light compact" aria-label="Post comment" title="Post comment" :disabled="commentBusy || commentsLoading || !body.trim()"><Send :size="16" /><span v-if="!overlay">Post</span></button>
                    </form>
                    <p v-else class="comments-login"><RouterLink class="text-action" :to="{ name: 'login', query: { redirect } }">Log in</RouterLink> to join the conversation.</p>
                </div>
                <div ref="commentsStream" class="comments-stream" :tabindex="overlay ? 0 : undefined">
                    <p v-if="commentsError" class="form-error" role="alert">Could not load comments. <button class="text-action" @click="loadComments(retryCommentsReset)">Try again</button></p>
                    <p v-if="!overlay && commentsLoading && !comments.length" class="comments-notice">Loading comments...</p>
                    <p v-else-if="commentsLoaded && !comments.length && !commentsError" class="comments-notice">No comments yet.</p>
                    <button v-if="overlay && nextCursor" class="button button-outline compact comments-more"
                        :disabled="commentsLoading || commentBusy" @click="loadComments(false)">{{ oldestFirst ? 'Show newer comments' : 'Show older comments' }}</button>
                    <TransitionGroup v-show="comments.length" tag="div" class="comment-list" name="comment-card" :css="overlay">
                        <article v-for="comment in displayedComments" :key="comment.id" class="comment-item">
                            <div class="comment-meta"><RouterLink :to="`/users/${comment.author.id}`">{{ comment.author.displayName || 'Creator' }}</RouterLink><time :datetime="comment.createdAt">{{ new Date(comment.createdAt).toLocaleDateString() }}</time><button v-if="session.user && session.user.id !== comment.author.id" class="icon-button comment-report" aria-label="Report comment" title="Report comment" @click="openReport('comment', comment.id)"><Flag :size="16" /></button><button v-if="session.user && (session.user.id === comment.author.id || session.user.id === authorId)" class="icon-button comment-delete" :disabled="commentBusy" aria-label="Delete comment" title="Delete comment" @click="deleteComment(comment)"><Trash2 :size="16" /></button></div>
                            <p>{{ comment.body }}</p>
                        </article>
                    </TransitionGroup>
                    <button v-if="!overlay && nextCursor" class="button button-outline compact" :disabled="commentsLoading || commentBusy" @click="loadComments(false)">{{ commentsLoading ? 'Loading...' : 'Show more' }}</button>
                </div>
            </section>
        </Transition>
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
<style scoped>
.video-engagement-overlay {
    position: absolute;
    inset: 12px 14px 50px;
    display: grid;
    grid-template: minmax(0, 1fr) auto auto / minmax(0, 1fr);
    gap: 8px;
    align-items: end;
    margin: 0;
}
.video-engagement-overlay .video-engagement-actions {
    grid-area: 2 / 1;
    display: flex;
    flex-wrap: nowrap;
    align-items: center;
    gap: 6px;
    z-index: 1;
    width: fit-content;
    max-width: 100%;
    pointer-events: auto;
}
.video-engagement-overlay .video-engagement-actions :deep(.button) {
    flex: none;
    min-width: 34px;
    min-height: 34px;
    padding: 0 7px;
    gap: 4px;
    border-radius: 7px;
    color: #f6f2ea;
    background: #292928;
}
.shorts-comments-stack {
    position: relative;
    isolation: isolate;
    flex: none;
}
.shorts-comments-toggle {
    position: relative;
}
.shorts-comments-layer {
    position: absolute;
    z-index: calc(0 - var(--stack-layer));
    inset: 0;
    transform: translateY(calc(var(--stack-layer) * 1px));
    border: 1px solid #50504c;
    border-radius: 7px;
    background: #292928;
    pointer-events: none;
}
.video-engagement-overlay .shorts-comments-sort[aria-pressed="true"],
.video-engagement-overlay .shorts-comments-toggle[aria-expanded="true"] {
    color: #e9cfa5;
}
.video-engagement-overlay .engagement-notice {
    position: absolute;
    top: 0;
    right: 0;
    max-width: min(100%, 320px);
}
.video-engagement-overlay .comments-section {
    grid-area: 1 / 1;
    display: flex;
    flex-direction: column;
    width: min(340px, 100%);
    max-height: 100%;
    min-height: 0;
    margin: 0;
    padding: 0;
    border: none;
    pointer-events: auto;
}
.video-engagement-overlay .comments-notice,
.video-engagement-overlay .comments-login {
    align-self: start;
    width: fit-content;
    margin: 0 0 8px;
    padding: 6px 10px;
    border-radius: 6px;
    background: rgb(20 20 20 / 78%);
}
.video-engagement-overlay .comments-stream {
    min-height: 0;
    overflow-y: auto;
    overflow-anchor: none;
    overscroll-behavior: contain;
    scrollbar-width: none;
    padding: 8px 2px;
    mask-image: linear-gradient(to bottom, transparent, black 8px, black calc(100% - 8px), transparent);
}
.video-engagement-overlay .comment-list { gap: 8px; margin: 0; }
.video-engagement-overlay .comments-more { margin-bottom: 8px; }
.video-engagement-overlay .comment-item {
    padding: 10px 12px;
    background: rgb(21 21 21 / 74%);
    border-color: rgb(255 255 255 / 28%);
    backdrop-filter: blur(8px);
}
.video-engagement-overlay .comments-login { align-self: center; margin: 0; }
.video-engagement-overlay .comment-posted { order: 2; margin: 6px 0 0; }
.video-engagement-overlay .comment-composer {
    --comment-compose-height: 39px;
    order: 1;
    display: flex;
    flex: none;
    gap: 6px;
    margin: 12px 0 0;
}
.video-engagement-overlay .comment-form {
    flex: 1;
    min-width: 0;
    flex-direction: row;
    align-items: stretch;
    gap: 6px;
    margin: 0;
}
.video-engagement-overlay .shorts-comments-sort,
.video-engagement-overlay .comment-form button {
    flex: none;
    width: var(--comment-compose-height);
    height: var(--comment-compose-height);
    padding: 0;
}
.video-engagement-overlay .shorts-comments-sort { background: rgb(20 20 20 / 84%); }
.video-engagement-overlay .comment-input textarea {
    display: block;
    height: var(--comment-compose-height);
    min-height: 0;
    padding: 7px 8px;
    resize: none;
    scrollbar-width: none;
    background: rgb(20 20 20 / 84%);
}
.video-engagement-overlay .comments-stream::-webkit-scrollbar,
.video-engagement-overlay .comment-input textarea::-webkit-scrollbar { display: none; }
.shorts-comments-enter-active,
.shorts-comments-leave-active {
    transition: transform 240ms ease, clip-path 240ms ease;
}
.shorts-comments-enter-from,
.shorts-comments-leave-to {
    transform: translateY(100%);
    clip-path: inset(0 0 100% 0);
}
.shorts-comments-enter-to,
.shorts-comments-leave-from {
    transform: translateY(0);
    clip-path: inset(0);
}
.video-engagement-overlay .shorts-comments-leave-active { pointer-events: none; }
.comment-card-enter-active,
.comment-card-move { transition: opacity 240ms ease, transform 240ms ease; }
.comment-card-enter-from { opacity: 0; transform: translateY(-10px); }
@media (prefers-reduced-motion: reduce) {
    .shorts-comments-enter-active,
    .shorts-comments-leave-active,
    .comment-card-enter-active,
    .comment-card-move { transition: none; }
}
.video-engagement-overlay dialog { pointer-events: auto; }
</style>

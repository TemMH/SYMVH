<script setup>
import { computed, nextTick, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue'
import { UserRound } from '@lucide/vue'
import VideoEngagement from '../components/VideoEngagement.vue'
import SubscribeButton from '../components/SubscribeButton.vue'
import { request } from '../api.js'
import { openVideo, player } from '../state.js'

const videos = ref([])
const position = ref(0)
const nextBefore = ref(null)
const loading = ref(false)
const failed = ref(false)
const overlay = ref(null)
const current = computed(() => videos.value[position.value])
const upcoming = computed(() => videos.value[position.value + 1])
const preparedComments = shallowRef(null)
let upcomingComments = null
let activeCommentPreload = null
let pendingPage = null
const controller = new AbortController()
const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)')
let lastWheel = 0
let touchStart = null
let dragOffset = 0
let moving = false
let slideAnimations = []

function select(index) {
    const video = videos.value[index]
    const prepared = upcomingComments?.id === video.id ? upcomingComments : null
    activeCommentPreload?.abort()
    activeCommentPreload = prepared?.controller ?? null
    preparedComments.value = prepared?.page ?? null
    position.value = index
    openVideo(video)
}

watch(upcoming, (video, _, onCleanup) => {
    const connection = navigator.connection
    const canPreload = video && !connection?.saveData && !['slow-2g', '2g'].includes(connection?.effectiveType)
    player.nextShort = canPreload ? video : null
    upcomingComments = null
    if (!canPreload) return

    const preload = new AbortController()
    const page = request(`/api/catalog/videos/${video.id}/comments`, { signal: preload.signal }).catch(() => null)
    upcomingComments = { id: video.id, page, controller: preload }
    onCleanup(() => {
        if (current.value?.id !== video.id || controller.signal.aborted) preload.abort()
    })
}, { flush: 'sync' })

watch([current, upcoming, nextBefore], ([video, next, cursor]) => {
    if (video && !next && cursor !== null) void load()
})

function load() {
    pendingPage ??= fetchPage()
    return pendingPage
}

async function fetchPage() {
    loading.value = true
    failed.value = false
    const first = videos.value.length === 0
    const params = new URLSearchParams({ shorts: '1' })
    if (nextBefore.value !== null) params.set('before', String(nextBefore.value))
    try {
        const page = await request(`/api/catalog/videos?${params}`, { signal: controller.signal })
        if (controller.signal.aborted) return
        videos.value.push(...page.items)
        nextBefore.value = page.nextBefore
        if (first && videos.value.length) select(0)
    } catch {
        if (!controller.signal.aborted) failed.value = true
    } finally {
        pendingPage = null
        loading.value = false
    }
}

function moveDrag(offset) {
    dragOffset = offset
    overlay.value?.parentElement?.style.setProperty('--shorts-drag', `${offset}px`)
}

function clearSlide() {
    slideAnimations.forEach(animation => animation.cancel())
    slideAnimations = []
}

async function slide(from, to, duration) {
    clearSlide()
    if (reducedMotion.matches) return

    const elements = [overlay.value?.parentElement?.querySelector('.player-short'), overlay.value]
    slideAnimations = elements.filter(Boolean).map(element => element.animate([from, to], {
        duration, fill: 'both', easing: 'cubic-bezier(.25, .65, .25, 1)',
    }))
    await Promise.allSettled(slideAnimations.map(animation => animation.finished))
}

function frame(offset, opacity = 1) {
    return { transform: `translateY(${offset}px)`, opacity }
}

async function move(direction) {
    if (moving || !current.value) return
    moving = true
    const target = position.value + direction
    try {
        if (target >= videos.value.length && nextBefore.value !== null) await load()
        if (controller.signal.aborted) return
        if (!videos.value[target]) {
            if (dragOffset) await slide(frame(dragOffset), frame(0), 180)
            return
        }

        const distance = Math.max(140, (overlay.value?.clientHeight ?? 0) * 0.28)
        await slide(frame(dragOffset), frame(-direction * distance, 0), 130)
        if (controller.signal.aborted) return
        moveDrag(0)
        select(target)
        await nextTick()
        if (!controller.signal.aborted) await slide(frame(direction * distance, 0), frame(0), 240)
    } finally {
        moveDrag(0)
        clearSlide()
        moving = false
    }
}

function onKey(event) {
    if (event.defaultPrevented || event.altKey || event.ctrlKey || event.metaKey || event.shiftKey
        || event.target.closest?.('input, textarea, select, video, dialog, .comments-section, [contenteditable=true]')) return
    if (!['ArrowUp', 'ArrowDown', 'PageUp', 'PageDown'].includes(event.key)) return
    if (!current.value) return
    event.preventDefault()
    if (!event.repeat) void move(event.key.endsWith('Up') ? -1 : 1)
}

function onWheel(event) {
    if (event.ctrlKey || !event.target.closest?.('.player-short')
        || Math.abs(event.deltaY) <= Math.abs(event.deltaX)) return
    event.preventDefault()
    const now = Date.now()
    const quiet = now - lastWheel > 240
    lastWheel = now
    if (quiet) void move(event.deltaY > 0 ? 1 : -1)
}

function storeTouch(event) {
    if (event.touches.length !== 1) {
        void cancelTouch()
        return
    }
    touchStart = !moving && event.target.closest?.('.player-short') ? event.touches[0] : null
}

function trackTouch(event) {
    if (!touchStart || moving || reducedMotion.matches || event.touches.length !== 1) return
    const touch = event.touches[0]
    const vertical = touch.clientY - touchStart.clientY
    if (Math.abs(vertical) <= Math.abs(touch.clientX - touchStart.clientX)) return
    const atEdge = vertical > 0 ? position.value === 0 : position.value + 1 >= videos.value.length && nextBefore.value === null
    const offset = vertical * (atEdge ? 0.25 : 1)
    moveDrag(Math.max(-180, Math.min(180, offset)))
}

function finishTouch(event) {
    if (!touchStart) return
    const end = event.changedTouches[0]
    const vertical = end ? touchStart.clientY - end.clientY : 0
    const horizontal = end ? touchStart.clientX - end.clientX : 0
    touchStart = null
    if (Math.abs(vertical) > 48 && Math.abs(vertical) > Math.abs(horizontal)) void move(vertical > 0 ? 1 : -1)
    else void cancelTouch()
}

async function cancelTouch() {
    touchStart = null
    if (moving || !dragOffset) return
    moving = true
    await slide(frame(dragOffset), frame(0), 180)
    moveDrag(0)
    clearSlide()
    moving = false
}

onMounted(() => {
    player.video = null
    void load()
    window.addEventListener('keydown', onKey)
    window.addEventListener('wheel', onWheel, { passive: false })
    window.addEventListener('touchstart', storeTouch, { passive: true })
    window.addEventListener('touchmove', trackTouch, { passive: true })
    window.addEventListener('touchend', finishTouch, { passive: true })
    window.addEventListener('touchcancel', cancelTouch, { passive: true })
})

onBeforeUnmount(() => {
    controller.abort()
    activeCommentPreload?.abort()
    player.nextShort = null
    moveDrag(0)
    clearSlide()
    if (player.video?.id === current.value?.id) player.video = null
    window.removeEventListener('keydown', onKey)
    window.removeEventListener('wheel', onWheel)
    window.removeEventListener('touchstart', storeTouch)
    window.removeEventListener('touchmove', trackTouch)
    window.removeEventListener('touchend', finishTouch)
    window.removeEventListener('touchcancel', cancelTouch)
})
</script>

<template>
    <div ref="overlay" class="shorts-view">
        <template v-if="current">
            <p v-if="failed" class="shorts-error form-error" role="alert">Could not load more videos. Swipe again to retry.</p>
            <VideoEngagement :key="current.id" :video-id="current.id" :author-id="current.author.id"
                :prepared-comments="preparedComments" redirect="/shorts" overlay>
                <template #author>
                    <RouterLink class="shorts-author" :to="`/users/${current.author.id}`">
                        <UserRound :size="23" />
                        <span class="shorts-byline">
                            <span>{{ current.author.displayName || 'Creator' }}</span>
                            <span class="shorts-views">{{ player.video?.viewCount ?? current.viewCount }} views</span>
                        </span>
                    </RouterLink>
                </template>
                <template #subscribe>
                    <SubscribeButton :author-id="current.author.id" redirect="/shorts" icon-only />
                </template>
                <template #title>
                    <div class="shorts-heading">
                        <h1><RouterLink :to="`/video/${current.id}`">{{ current.title }}</RouterLink></h1>
                    </div>
                </template>
            </VideoEngagement>
        </template>
        <div v-else class="empty-state">
            <p v-if="loading">Loading short videos…</p>
            <template v-else-if="failed">
                <p>Could not load short videos.</p>
                <button type="button" class="text-action" @click="load">Try again</button>
            </template>
            <template v-else>
                <h1>No short videos yet</h1>
                <RouterLink class="text-action" to="/">Browse all videos</RouterLink>
            </template>
        </div>
    </div>
</template>

<style scoped>
.shorts-view { grid-area: 1 / 1; position: relative; min-width: 0; min-height: 0; pointer-events: none; }
.shorts-view .empty-state { margin: 12px; pointer-events: auto; }
.shorts-heading {
    grid-area: 3 / 1; width: fit-content; max-width: 100%; min-width: 0;
    padding: 3px 8px; border-radius: 7px; background: rgb(19 19 19 / 72%); pointer-events: auto;
}
.shorts-heading h1 { margin: 0; font-size: clamp(1rem, 2.1vw, 1.45rem); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.shorts-author { display: inline-flex; gap: 6px; align-items: center; min-width: 0; margin-right: 4px; font-size: .85rem; }
.shorts-author svg { flex: none; }
.shorts-byline { display: grid; min-width: 0; }
.shorts-byline > span { overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
.shorts-views { font-size: .75rem; color: #ddd8cf; }
.shorts-error { position: absolute; inset: 12px auto auto 14px; }
</style>

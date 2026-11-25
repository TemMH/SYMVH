<script setup>
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowUpRight, Bell, Clapperboard, Compass, Film, GalleryVertical, Images, LogIn, LogOut, MessageCircle, Plus, Search, Settings, UserRound, UsersRound, X } from '@lucide/vue'
import { request } from './api.js'
import { features, player, refreshFeatures, refreshSession, session } from './state.js'
import { advancePlayback } from './playbackProgress.js'
import NotificationCenter from './components/NotificationCenter.vue'

const route = useRoute()
const router = useRouter()
const sessionError = ref(false)
const notificationCenter = ref(null)
const mediaElements = new Map()
let playbackProgress = { playedSeconds: 0, lastPosition: null }
let viewSent = false
let viewSending = false
let viewToken = null
let viewStarting = false
let viewRetryAt = 0
let viewTimer = null
const activeWatch = computed(
    () => route.name === 'watch' && Number(route.params.id) === player.video?.id,
)
const activeShort = computed(() => route.name === 'shorts' && player.video?.showInShorts === true)
const playerVideos = computed(() => {
    if (!player.video) return []
    const next = player.nextShort
    return activeShort.value && next && next.id !== player.video.id ? [player.video, next] : [player.video]
})

function rememberMedia(id, element) {
    if (element) mediaElements.set(id, element)
    else mediaElements.delete(id)
}

watch(() => player.video?.id, (_, previousId) => {
    const previous = mediaElements.get(previousId)
    if (previous && route.name === 'shorts') {
        previous.pause()
        if (previous.currentTime > 0) previous.currentTime = 0
    }
    playbackProgress = { playedSeconds: 0, lastPosition: null }
    viewSent = false
    viewSending = false
    viewToken = null
    viewStarting = false
    viewRetryAt = 0
    clearTimeout(viewTimer)
}, { flush: 'sync' })
watch(() => player.video?.id, id => {
    if (activeShort.value) mediaElements.get(id)?.play().catch(() => {})
}, { flush: 'post' })
watch(playerVideos, (videos, previous) => {
    for (const { id } of previous) {
        if (videos.some(video => video.id === id)) continue
        const element = mediaElements.get(id)
        if (!element) continue
        element.pause()
        element.removeAttribute('src')
        element.load()
    }
})
onBeforeUnmount(() => clearTimeout(viewTimer))

async function startView() {
    if (!player.video || viewToken || viewStarting || viewSent || Date.now() < viewRetryAt) return
    const current = player.video
    viewStarting = true
    try {
        const result = await request(`/api/catalog/videos/${current.id}/views/start`, { method: 'POST' })
        if (player.video === current) {
            viewToken = result.token
            if (playbackProgress.reached) void confirmView(current)
        }
    } catch {
        if (player.video === current) viewRetryAt = Date.now() + 60000
    } finally {
        if (player.video === current) viewStarting = false
    }
}

async function confirmView(current) {
    if (player.video !== current || viewSent || viewSending || !viewToken || Date.now() < viewRetryAt) return
    viewSending = true
    try {
        const result = await request(`/api/catalog/videos/${current.id}/views`, { method: 'POST', body: { token: viewToken } })
        if (player.video === current) { current.viewCount = result.views; viewSent = true }
    } catch (error) {
        if (player.video === current) {
            if (error.status === 400) { viewToken = null; viewRetryAt = Date.now() + 60000 }
            else {
                const delay = error.status === 425 ? 1500 : 60000
                viewRetryAt = Date.now() + delay
                clearTimeout(viewTimer)
                viewTimer = setTimeout(() => confirmView(current), delay + 50)
            }
        }
    } finally {
        if (player.video === current) viewSending = false
    }
}

async function recordPlayback(event) {
    const video = event.target
    const current = player.video
    playbackProgress = advancePlayback(playbackProgress, { position: video.currentTime, duration: video.duration, paused: video.paused, seeking: video.seeking, playbackRate: video.playbackRate })
    if (!player.video || viewSent) return
    if (!viewToken) await startView()
    if (playbackProgress.reached && viewToken) await confirmView(current)
}

onMounted(async () => {
    void refreshFeatures()
    try {
        await refreshSession()
    } catch {
        sessionError.value = true
    }
})

async function logout() {
    try {
        await request('/api/logout', { method: 'POST', token: session.user.csrfToken })
        session.user = null
        if (route.name === 'upload') router.push('/')
    } catch {
        sessionError.value = true
    }
}
</script>

<template>
    <div class="app-shell" :class="{ 'watch-shell': route.name === 'watch', 'guest-shell': !session.user }">
        <aside v-if="session.user" class="rail" aria-label="Main navigation">
            <RouterLink class="brand-mark" to="/" aria-label="K-PAC — home"
                >K<span>.</span></RouterLink
            >
            <nav class="rail-nav">
                <RouterLink to="/subscriptions" class="rail-link" :class="{ active: route.name === 'subscriptions' }" title="Subscriptions" aria-label="Subscriptions"><UsersRound :size="21" /><span>Following</span></RouterLink>
                <RouterLink to="/search" class="rail-link" :class="{ active: route.name === 'search' }" title="Search" aria-label="Search"><Search :size="21" /><span>Search</span></RouterLink>
                <RouterLink
                    to="/"
                    class="rail-link"
                    :class="{ active: route.name === 'catalog' || route.name === 'watch' }"
                    title="Catalog"
                >
                    <Compass :size="21" /><span>Explore</span>
                </RouterLink>
                <RouterLink to="/shorts" class="rail-link" :class="{ active: route.name === 'shorts' }" title="Short videos" aria-label="Short videos"><GalleryVertical :size="21" /><span>Shorts</span></RouterLink>
                <button class="rail-link future-nav" disabled title="Photos — coming soon" aria-label="Photos — coming soon"><Images :size="21" /></button>
                <button class="rail-link future-nav" disabled title="Messages — coming soon" aria-label="Messages — coming soon"><MessageCircle :size="21" /></button>
                <RouterLink to="/studio" class="rail-link" :class="{ active: ['studio', 'my-videos'].includes(route.name) }" title="Creator studio" aria-label="Creator studio"><Film :size="21" /><span>Studio</span></RouterLink>
                <RouterLink v-if="session.user.roles?.includes('ROLE_MODERATOR')" to="/moderation" class="rail-link" :class="{ active: route.name === 'moderation' }" title="Moderation"><UsersRound :size="21" /><span>Moderation</span></RouterLink>
                <RouterLink
                    v-if="features.videoUploadsEnabled"
                    to="/upload"
                    class="rail-link"
                    :class="{ active: route.name === 'upload' }"
                    title="Upload video"
                >
                    <Clapperboard :size="21" /><span>Create</span>
                </RouterLink>
            </nav>
            <div class="rail-bottom">K<span>©</span></div>
        </aside>

        <div class="page-shell">
            <header v-if="session.user" class="topbar">
                <RouterLink class="wordmark" to="/">K-PAC<span> / VIDEO AND PEOPLE</span></RouterLink>
                <div class="top-actions">
                    <RouterLink v-if="features.videoUploadsEnabled" class="top-upload" to="/upload"
                        ><Plus :size="17" /><span>Upload video</span></RouterLink
                    >
                    <template v-if="session.user">
                        <RouterLink class="icon-button" to="/settings" title="Settings" aria-label="Settings"><Settings :size="19" /></RouterLink>
                        <button class="icon-button notification-trigger" title="Notifications" aria-label="Notifications" @click="notificationCenter?.open()"><Bell :size="19" /><span v-if="notificationCenter?.unreadCount" class="notification-badge">{{ notificationCenter.unreadCount }}</span></button>
                        <RouterLink class="user-label" :to="`/users/${session.user.id}`"
                            ><UserRound :size="15" /> My profile</RouterLink
                        >
                        <button
                            class="icon-button"
                            title="Log out"
                            aria-label="Log out"
                            @click="logout"
                        >
                            <LogOut :size="19" />
                        </button>
                    </template>
                    <RouterLink v-else class="login-link" to="/login"
                        ><LogIn :size="16" /><span>Log in</span></RouterLink
                    >
                </div>
            </header>
            <p v-if="sessionError" class="global-error" role="status">
                Could not connect to the server. Check your connection and refresh the page.
            </p>

            <main class="content" :class="{ 'watch-content': route.name === 'watch', 'shorts-content': route.name === 'shorts' }">
                <section
                    v-show="player.video && (route.name !== 'watch' || activeWatch) && (route.name !== 'shorts' || activeShort)"
                    class="player"
                    :class="{ 'player-mini': !activeWatch && !activeShort, 'player-short': activeShort }"
                    aria-label="Video player"
                >
                    <div v-if="!activeWatch && !activeShort" class="mini-header">
                        <RouterLink :to="`/video/${player.video?.id}`">{{
                            player.video?.title
                        }}</RouterLink>
                        <button
                            class="icon-button"
                            aria-label="Close player"
                            @click="player.video = null"
                        >
                            <X :size="16" />
                        </button>
                    </div>
                    <video
                        v-for="video in playerVideos"
                        v-show="video.id === player.video?.id"
                        :key="video.id"
                        :ref="element => rememberMedia(video.id, element)"
                        :src="video.playUrl"
                        :poster="activeShort ? video.thumbnailUrl : undefined"
                        :muted="activeShort"
                        :preload="activeShort ? 'auto' : undefined"
                        :controls="video.id === player.video?.id"
                        :autoplay="video.id === player.video?.id"
                        playsinline
                        @play="video.id === player.video?.id && startView()"
                        @timeupdate="video.id === player.video?.id && recordPlayback($event)"
                        @seeked="video.id === player.video?.id && (playbackProgress.lastPosition = null)"
                    />
                </section>
                <RouterView />
            </main>

            <footer v-if="route.name !== 'shorts'" class="footer">
                <span>K-PAC © 2026</span
                ><span class="footer-message"
                    >A place for stories worth sharing. <ArrowUpRight :size="14" />
                    <RouterLink v-if="!session.user && !session.loading" class="footer-login" :to="{ name: 'login', query: { redirect: route.fullPath } }">Log in</RouterLink>
                </span>
            </footer>
        </div>
        <aside v-if="session.user" class="watch-rail-right" aria-label="Account navigation">
            <RouterLink v-if="session.user" class="watch-rail-action" :to="`/users/${session.user.id}`" title="My profile" aria-label="My profile"><UserRound :size="24" /></RouterLink>
            <RouterLink v-else class="watch-rail-action" to="/login" title="Log in" aria-label="Log in"><UserRound :size="24" /></RouterLink>
            <RouterLink class="watch-rail-action" to="/settings" title="Settings" aria-label="Settings"><Settings :size="24" /></RouterLink>
            <button class="watch-rail-action notification-trigger" title="Notifications" aria-label="Notifications" @click="notificationCenter?.open()"><Bell :size="24" /><span v-if="notificationCenter?.unreadCount" class="notification-badge">{{ notificationCenter.unreadCount }}</span></button>
            <RouterLink class="watch-rail-action" to="/friends" title="Friends" aria-label="Friends"><UsersRound :size="24" /></RouterLink>
            <button v-if="session.user" class="watch-rail-action watch-rail-logout" title="Log out" aria-label="Log out" @click="logout"><LogOut :size="24" /></button>
        </aside>
        <NotificationCenter ref="notificationCenter" />
    </div>
</template>

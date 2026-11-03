<script setup>
import { computed, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowUpRight, Clapperboard, Compass, LogIn, LogOut, Plus, UserRound, X } from '@lucide/vue'
import { request } from './api.js'
import { player, refreshSession, session } from './state.js'

const route = useRoute()
const router = useRouter()
const sessionError = ref(false)
const activeWatch = computed(
    () => route.name === 'watch' && Number(route.params.id) === player.video?.id,
)

onMounted(async () => {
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
    <div class="app-shell">
        <aside class="rail" aria-label="Main navigation">
            <RouterLink class="brand-mark" to="/" aria-label="K-PAC — home"
                >K<span>.</span></RouterLink
            >
            <nav class="rail-nav">
                <RouterLink
                    to="/"
                    class="rail-link"
                    :class="{ active: route.name === 'catalog' || route.name === 'watch' }"
                    title="Catalog"
                >
                    <Compass :size="21" /><span>Explore</span>
                </RouterLink>
                <RouterLink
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
            <header class="topbar">
                <RouterLink class="wordmark" to="/">K-PAC<span> / VIDEO AND PEOPLE</span></RouterLink>
                <div class="top-actions">
                    <RouterLink class="top-upload" to="/upload"
                        ><Plus :size="17" /><span>Upload video</span></RouterLink
                    >
                    <template v-if="session.user">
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

            <main class="content" :class="{ 'watch-content': route.name === 'watch' }">
                <section
                    v-show="player.video && (route.name !== 'watch' || activeWatch)"
                    class="player"
                    :class="{ 'player-mini': !activeWatch }"
                    aria-label="Video player"
                >
                    <div v-if="!activeWatch" class="mini-header">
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
                        v-if="player.video"
                        :key="player.video.id"
                        :src="player.video.playUrl"
                        controls
                        autoplay
                        playsinline
                    />
                </section>
                <RouterView />
            </main>

            <footer class="footer">
                <span>K-PAC © 2026</span
                ><span
                    >A place for stories worth sharing. <ArrowUpRight :size="14"
                /></span>
            </footer>
        </div>
    </div>
</template>

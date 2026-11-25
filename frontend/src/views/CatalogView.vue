<script setup>
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { ArrowDownRight, ArrowRight, Clapperboard, LoaderCircle } from '@lucide/vue'
import VideoCard from '../components/VideoCard.vue'
import { request } from '../api.js'
import { features, session } from '../state.js'
import { useRouter } from 'vue-router'

const router = useRouter()
const searchQuery = ref('')
let searchTimer
function search() { clearTimeout(searchTimer); if ([...searchQuery.value.trim()].length >= 3) router.push({ name: 'search', query: { q: searchQuery.value.trim() } }) }
watch(searchQuery, () => { clearTimeout(searchTimer); if ([...searchQuery.value.trim()].length >= 3) searchTimer = setTimeout(search, 300) })
onBeforeUnmount(() => clearTimeout(searchTimer))

const categories = [
    { value: '', label: 'All videos' },
    { value: 'sport', label: 'Sports' },
    { value: 'games', label: 'Gaming' },
    { value: 'economy', label: 'Economy' },
    { value: 'transport', label: 'Transport' },
]
const category = ref('')
const videos = ref([])
const nextBefore = ref(null)
const loading = ref(true)
const loadingMore = ref(false)
const error = ref(false)
let requestNumber = 0

async function load(reset = true) {
    const current = ++requestNumber
    if (reset) {
        loading.value = true
        videos.value = []
        nextBefore.value = null
    } else loadingMore.value = true
    error.value = false
    const params = new URLSearchParams({ limit: '12' })
    if (category.value) params.set('category', category.value)
    if (!reset && nextBefore.value) params.set('before', nextBefore.value)
    try {
        const page = await request(`/api/catalog/videos?${params}`)
        if (current !== requestNumber) return
        videos.value = reset ? page.items : [...videos.value, ...page.items]
        nextBefore.value = page.nextBefore
    } catch {
        if (current === requestNumber) error.value = true
    } finally {
        if (current === requestNumber) {
            loading.value = false
            loadingMore.value = false
        }
    }
}

onMounted(() => load())
watch(category, () => load())
</script>

<template>
    <div class="catalog-page">
        <form class="catalog-search" @submit.prevent="search"><label class="visually-hidden" for="catalog-search">Search videos and creators</label><input id="catalog-search" v-model="searchQuery" maxlength="200" placeholder="Search videos and creators (3+ characters)" required><button class="button button-light" :disabled="[...searchQuery.trim()].length < 3">Search</button></form>
        <section class="hero">
            <div class="hero-grain" aria-hidden="true"></div>
            <div class="hero-orbit orbit-one" aria-hidden="true"></div>
            <div class="hero-orbit orbit-two" aria-hidden="true"></div>
            <div class="hero-content">
                <span class="eyebrow"
                    ><span class="status-dot"></span> A SPACE FOR YOUR STORIES</span
                >
                <h1>Watch.<br /><span>Feel.</span><br />Share.</h1>
                <p>
                    Videos, ideas, and people worth discovering. Find your story on K-PAC.
                </p>
                <a v-if="session.user" class="button button-light" href="#catalog"
                    >Explore videos <ArrowDownRight :size="17"
                /></a>
                <RouterLink v-else-if="!session.loading" class="button button-light" :to="{ name: 'login' }">Join K-PAC <ArrowRight :size="17" /></RouterLink>
            </div>
            <div class="hero-side">
                <span>01 / 01</span><span>YOUR PERSPECTIVE<br />MATTERS</span>
            </div>
            <div class="hero-foot">
                <span>NEW STORIES START HERE</span><span>SCROLL DOWN ↓</span>
            </div>
        </section>

        <section id="catalog" class="catalog-section">
            <div class="section-heading">
                <div>
                    <span class="eyebrow muted">WATCH AND DISCOVER</span>
                    <h2>Videos for you<span class="heading-dot">.</span></h2>
                </div>
                <RouterLink to="/shorts" class="text-action">Short videos <ArrowRight :size="15" /></RouterLink>
            </div>
            <div class="filters" aria-label="Video categories">
                <button
                    v-for="item in categories"
                    :key="item.value"
                    :class="{ selected: category === item.value }"
                    @click="category = item.value"
                >
                    {{ item.label }}
                </button>
            </div>
            <div v-if="loading" class="empty-state">
                <LoaderCircle class="spin" :size="24" />
                <p>Loading videos...</p>
            </div>
            <div v-else-if="error && !videos.length" class="empty-state">
                <p>Could not load the catalog.</p>
                <button class="text-action" @click="load()">Try again ↗</button>
            </div>
            <div v-else-if="!videos.length" class="empty-state">
                <span class="empty-icon"><Clapperboard :size="23" /></span>
                <h3>Nothing here yet</h3>
                <p>There are no published videos in this category yet.</p>
                <RouterLink v-if="features.videoUploadsEnabled" to="/upload" class="text-action">Upload the first video ↗</RouterLink>
            </div>
            <template v-else>
                <div class="video-grid">
                    <VideoCard v-for="video in videos" :key="video.id" :video="video" />
                </div>
                <div v-if="error" class="inline-error" role="status">
                    Could not load more videos. Please try again.
                </div>
                <div v-if="nextBefore" class="more-row">
                    <button
                        class="button button-outline"
                        :disabled="loadingMore"
                        @click="load(false)"
                    >
                        {{ loadingMore ? 'Loading...' : 'Show more' }}
                        <ArrowRight :size="16" />
                    </button>
                </div>
            </template>
        </section>
    </div>
</template>

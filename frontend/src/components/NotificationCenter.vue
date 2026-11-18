<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { request } from '../api.js'
import { session } from '../state.js'

const dialog = ref(null)
const items = ref([])
const unreadCount = ref(0)
const nextBefore = ref(null)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
let generation = 0
let timer
let controller

async function load(more = false) {
    if (!session.user || loading.value) return
    const version = generation
    controller = new AbortController()
    loading.value = true
    error.value = ''
    try {
        const suffix = more && nextBefore.value ? `?before=${nextBefore.value}` : ''
        const result = await request(`/api/me/notifications${suffix}`, { signal: controller.signal })
        if (version !== generation) return
        items.value = more ? [...items.value, ...result.items] : result.items
        nextBefore.value = result.nextBefore
        unreadCount.value = result.unreadCount
    } catch (caught) {
        if (version === generation && caught.name !== 'AbortError') error.value = 'Could not load notifications. Please try again.'
    } finally {
        if (version === generation) loading.value = false
    }
}

function open() {
    if (!session.user) return
    dialog.value.showModal()
    void load()
}

async function markRead(item) {
    if (busy.value || !session.user) return
    const version = generation
    busy.value = true
    try {
        await request(`/api/me/notifications/${item.id}/read`, { method: 'POST', token: session.user.notificationCsrfToken })
        if (version !== generation) return
        if (!item.read_at) { item.read_at = new Date().toISOString(); unreadCount.value = Math.max(0, unreadCount.value - 1) }
    } catch {
        if (version === generation) error.value = 'Could not mark the notification as read.'
    } finally {
        if (version === generation) busy.value = false
    }
}

watch(() => session.user?.id, () => {
    generation++
    controller?.abort()
    clearInterval(timer)
    dialog.value?.close()
    items.value = []
    unreadCount.value = 0
    nextBefore.value = null
    loading.value = false
    busy.value = false
    error.value = ''
    if (session.user) {
        void load()
        timer = setInterval(() => { if (!document.hidden && !dialog.value?.open) void load() }, 30000)
    }
}, { immediate: true })

onBeforeUnmount(() => { generation++; controller?.abort(); clearInterval(timer) })
defineExpose({ open, unreadCount })
</script>

<template>
    <dialog ref="dialog" class="profile-dialog notification-dialog" aria-labelledby="notification-heading" @click.self="dialog.close()">
        <div class="profile-dialog-heading"><h2 id="notification-heading">Notifications</h2><button class="icon-button" aria-label="Close notifications" @click="dialog.close()">✕</button></div>
        <p v-if="error" role="alert">{{ error }} <button class="text-action" @click="load()">Try again</button></p>
        <p v-if="loading && !items.length" role="status">Loading notifications...</p>
        <p v-else-if="!items.length && !error">You're all caught up.</p>
        <article v-for="item in items" :key="item.id" class="notification-item" :class="{ unread: !item.read_at }">
            <h3 v-if="item.action === 'published'">New video from a creator you follow</h3>
            <h3 v-else>Your {{ item.content_type }} was {{ item.action }}</h3>
            <p class="notification-content">{{ item.content_snapshot }}</p>
            <RouterLink v-if="item.action === 'published'" class="text-action" :to="`/video/${item.content_id}`" @click="dialog.close()">Watch video ↗</RouterLink>
            <p v-if="item.explanation"><strong>Moderator's explanation:</strong> {{ item.explanation }}</p>
            <small>{{ new Date(item.created_at.replace(' ', 'T') + 'Z').toLocaleString() }}</small>
            <button v-if="!item.read_at" class="text-action" :disabled="busy" @click="markRead(item)">Mark as read</button>
        </article>
        <button v-if="nextBefore" class="button button-outline compact" :disabled="loading" @click="load(true)">Show more</button>
    </dialog>
</template>

<style scoped>
.notification-dialog { overflow-y: auto; }
.notification-item { margin-top: 18px; padding: 14px; border: 1px solid #45413a; border-radius: 8px; overflow-wrap: anywhere; }
.notification-item.unread { border-color: var(--accent); }
.notification-item h3 { margin: 0 0 10px; font-size: 16px; }
.notification-item small { display: block; color: #aaa; margin: 12px 0; }
.notification-content { white-space: pre-wrap; }
</style>

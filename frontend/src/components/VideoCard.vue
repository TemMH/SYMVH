<script setup>
import { Play } from '@lucide/vue'

defineProps({ video: { type: Object, required: true } })

function duration(seconds) {
    if (seconds == null) return ''
    return `${Math.floor(seconds / 60)}:${String(seconds % 60).padStart(2, '0')}`
}
</script>

<template>
    <RouterLink :to="`/video/${video.id}`" class="video-card">
        <div class="card-art">
            <img
                v-if="video.thumbnailUrl"
                :src="video.thumbnailUrl"
                :alt="`Thumbnail: ${video.title}`"
                loading="lazy"
            />
            <div v-else class="card-placeholder"><span>K-PAC</span><Play :size="26" /></div>
            <span v-if="video.durationSeconds" class="duration">{{
                duration(video.durationSeconds)
            }}</span>
            <span class="card-play"><Play :size="16" fill="currentColor" /></span>
        </div>
        <div class="card-info">
            <span class="avatar-small">{{
                (video.author.displayName || 'C').slice(0, 1).toUpperCase()
            }}</span>
            <div class="card-copy">
                <h3>{{ video.title }}</h3>
                <p>{{ video.author.displayName || 'Creator' }}</p>
            </div>
            <span class="card-arrow">↗</span>
        </div>
    </RouterLink>
</template>

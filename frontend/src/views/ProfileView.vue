<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { ArrowLeft, Camera, UserRound } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { session } from '../state.js'

const route = useRoute()
const profile = ref(null)
const loading = ref(true)
const loadError = ref('')
const message = ref('')
const error = ref('')
const editing = ref(false)
const busy = ref(false)
const displayName = ref('')
const bio = ref('')
const avatarVersion = ref(0)
const isOwner = computed(() => session.user && Number(route.params.id) === session.user.id)
const avatarUrl = computed(() => profile.value?.avatarUrl ? `${profile.value.avatarUrl}?v=${avatarVersion.value}` : null)

watch(() => route.params.id, async (id, _, onCleanup) => {
    const controller = new AbortController()
    onCleanup(() => controller.abort())
    profile.value = null
    loading.value = true
    loadError.value = ''
    error.value = ''
    message.value = ''
    editing.value = false
    try {
        profile.value = await request(`/api/users/${encodeURIComponent(id)}/profile`, { signal: controller.signal })
    } catch (caught) {
        if (caught.name !== 'AbortError') loadError.value = caught.status === 404 ? 'Profile not found.' : 'Could not load this profile.'
    } finally {
        if (!controller.signal.aborted) loading.value = false
    }
}, { immediate: true })

function editProfile() {
    displayName.value = profile.value.displayName || ''
    bio.value = profile.value.bio || ''
    error.value = ''
    message.value = ''
    editing.value = true
}

async function saveProfile() {
    if (!isOwner.value || busy.value) return
    const name = displayName.value.trim()
    if (!name) {
        error.value = 'Please enter a display name.'
        return
    }
    const id = profile.value.id
    busy.value = true
    error.value = ''
    try {
        const updated = await request('/api/me/profile', {
            method: 'PATCH',
            token: session.user.profileCsrfToken,
            body: { displayName: name, bio: bio.value },
        })
        if (profile.value?.id === id) {
            profile.value = updated
            editing.value = false
            message.value = 'Profile saved.'
        }
    } catch (caught) {
        error.value = friendlyError(caught)
    } finally {
        busy.value = false
    }
}

async function changeAvatar(event) {
    const selected = event.target.files?.[0]
    event.target.value = ''
    if (!selected || !isOwner.value || busy.value) return
    message.value = ''
    error.value = ''
    if (!['image/jpeg', 'image/png'].includes(selected.type) || selected.size > 2 * 1024 * 1024) {
        error.value = 'Choose a JPEG or PNG image up to 2 MiB.'
        return
    }
    const id = profile.value.id
    const body = new FormData()
    body.set('avatar', selected)
    busy.value = true
    try {
        const updated = await request('/api/me/avatar', { method: 'POST', token: session.user.profileCsrfToken, body })
        if (profile.value?.id === id) {
            profile.value = updated
            avatarVersion.value++
            message.value = 'Profile picture updated.'
        }
    } catch (caught) {
        error.value = caught.status === 422 ? 'Invalid image. Use JPEG or PNG up to 2 MiB and 4096 × 4096 pixels.' : friendlyError(caught)
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <div class="profile-page">
        <RouterLink class="back-link" to="/"><ArrowLeft :size="16" /> Back to catalog</RouterLink>
        <div v-if="loading" class="empty-state">Loading profile...</div>
        <div v-else-if="loadError" class="empty-state" role="alert">{{ loadError }}</div>
        <template v-else-if="profile">
            <div class="profile-heading">
                <label class="profile-avatar" :class="{ 'profile-avatar-editable': isOwner }">
                    <img v-if="avatarUrl" :src="avatarUrl" alt="Profile picture" />
                    <UserRound v-else :size="46" />
                    <template v-if="isOwner">
                        <span class="profile-avatar-overlay" aria-hidden="true"><Camera :size="27" /></span>
                        <input type="file" accept="image/jpeg,image/png" :disabled="busy" aria-label="Change profile picture" aria-describedby="avatar-help" @change="changeAvatar" />
                    </template>
                </label>
                <div>
                    <span class="eyebrow muted">K-PAC CREATOR</span>
                    <h1>{{ profile.displayName || 'Creator' }}<span class="heading-dot">.</span></h1>
                    <p class="profile-count">{{ profile.subscriberCount }} {{ profile.subscriberCount === 1 ? 'subscriber' : 'subscribers' }}</p>
                </div>
                <button v-if="isOwner && !editing" class="button button-outline compact profile-edit" @click="editProfile">Edit profile</button>
            </div>
            <div class="profile-body">
                <span class="eyebrow muted">ABOUT</span>
                <p class="profile-bio">{{ profile.bio || 'No bio yet.' }}</p>
                <template v-if="isOwner">
                    <p id="avatar-help" class="form-help">JPEG or PNG · up to 2 MiB · max 4096 × 4096 pixels</p>
                </template>
                <p v-if="message" class="success-box" role="status">{{ message }}</p>
                <p v-if="error" class="form-error" role="alert">{{ error }}</p>
                <form v-if="editing && isOwner" class="profile-form" @submit.prevent="saveProfile">
                    <label>Display name<input v-model="displayName" maxlength="80" required /></label>
                    <label>Bio<textarea v-model="bio" maxlength="2000" rows="5"></textarea></label>
                    <div class="profile-actions">
                        <button class="button button-light" :disabled="busy">{{ busy ? 'Saving...' : 'Save changes' }}</button>
                        <button type="button" class="button button-quiet" :disabled="busy" @click="editing = false">Cancel</button>
                    </div>
                </form>
            </div>
        </template>
    </div>
</template>

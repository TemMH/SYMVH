<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute } from 'vue-router'
import { Camera, UserRound } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { features, session } from '../state.js'
import AuthorVideos from '../components/AuthorVideos.vue'
import SubscribeButton from '../components/SubscribeButton.vue'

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
const coverVersion = ref(0)
const bioDialog = ref(null)
const isOwner = computed(() => session.user && Number(route.params.id) === session.user.id)
const canUploadImages = computed(() => isOwner.value && features.profileImageUploadsEnabled)
const avatarUrl = computed(() => profile.value?.avatarUrl ? `${profile.value.avatarUrl}?v=${avatarVersion.value}` : null)
const coverUrl = computed(() => profile.value?.coverUrl ? `${profile.value.coverUrl}?v=${coverVersion.value}` : null)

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

async function changeImage(event, kind) {
    const selected = event.target.files?.[0]
    event.target.value = ''
    if (!selected || !isOwner.value || busy.value) return
    message.value = ''
    error.value = ''
    if (!['image/jpeg', 'image/png'].includes(selected.type) || selected.size > 2 * 1024 * 1024) {
        error.value = 'Invalid image. Use JPEG or PNG up to 2 MiB and 4096 × 4096 pixels.'
        return
    }
    const id = profile.value.id
    const body = new FormData()
    body.set(kind, selected)
    busy.value = true
    try {
        const updated = await request(`/api/me/${kind}`, { method: 'POST', token: session.user.profileCsrfToken, body })
        if (profile.value?.id === id) {
            profile.value = updated
            if (kind === 'avatar') avatarVersion.value++
            else coverVersion.value++
            message.value = kind === 'avatar' ? 'Profile picture updated.' : 'Cover picture updated.'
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
        <div v-if="loading" class="empty-state">Loading profile...</div>
        <div v-else-if="loadError" class="empty-state" role="alert">{{ loadError }}</div>
        <template v-else-if="profile">
            <div class="profile-cover">
                <img v-if="coverUrl" :src="coverUrl" alt="" />
                <label v-if="canUploadImages" class="profile-cover-edit" title="Change cover picture">
                    <span class="profile-cover-overlay" aria-hidden="true"><Camera :size="30" /></span>
                    <input type="file" accept="image/jpeg,image/png" :disabled="busy" aria-label="Change cover picture" @change="changeImage($event, 'cover')" />
                </label>
            </div>
            <div class="profile-heading">
                <label class="profile-avatar" :class="{ 'profile-avatar-editable': canUploadImages }">
                    <img v-if="avatarUrl" :src="avatarUrl" alt="Profile picture" />
                    <UserRound v-else :size="46" />
                    <template v-if="canUploadImages">
                        <span class="profile-avatar-overlay" aria-hidden="true"><Camera :size="27" /></span>
                        <input type="file" accept="image/jpeg,image/png" :disabled="busy" aria-label="Change profile picture" @change="changeImage($event, 'avatar')" />
                    </template>
                </label>
                <div class="profile-intro">
                    <span class="eyebrow muted">K-PAC CREATOR</span>
                    <h1>{{ profile.displayName || 'Creator' }}<span class="heading-dot">.</span></h1>
                    <p class="profile-count">{{ profile.subscriberCount }} {{ profile.subscriberCount === 1 ? 'subscriber' : 'subscribers' }} · {{ profile.videoCount }} {{ profile.videoCount === 1 ? 'video' : 'videos' }}</p>
                    <div class="profile-bio-row"><p class="profile-bio-preview">{{ profile.bio || 'No bio yet.' }}</p><button v-if="profile.bio" type="button" class="profile-more" @click="bioDialog.showModal()">More</button></div>
                    <SubscribeButton :author-id="profile.id" :redirect="route.fullPath" @change="profile.subscriberCount = Math.max(0, profile.subscriberCount + $event)" />
                </div>
                <button v-if="isOwner && !editing" class="button button-outline compact profile-edit" @click="editProfile">Edit profile</button>
            </div>
            <div class="profile-body">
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
            <dialog ref="bioDialog" class="profile-dialog" aria-labelledby="profile-dialog-title" @click.self="bioDialog.close()">
                <div class="profile-dialog-heading"><h2 id="profile-dialog-title">{{ profile.displayName || 'Creator' }}</h2><button type="button" class="icon-button" aria-label="Close" @click="bioDialog.close()">✕</button></div>
                <p class="profile-bio">{{ profile.bio }}</p>
            </dialog>
            <AuthorVideos :author-id="profile.id" />
        </template>
    </div>
</template>

<script setup>
import { onBeforeUnmount, ref, watch } from 'vue'
import { request } from '../api.js'
import { session } from '../state.js'

const emailEnabled = ref(true)
const inAppEnabled = ref(true)
const loading = ref(false)
const saving = ref(false)
const loaded = ref(false)
const error = ref('')
const saved = ref(false)
let generation = 0
let controller

async function load() {
    const version = ++generation
    controller?.abort()
    loaded.value = false
    error.value = ''
    saved.value = false
    saving.value = false
    loading.value = false
    if (!session.user) return
    controller = new AbortController()
    loading.value = true
    try {
        const settings = await request('/api/me/settings/notifications', { signal: controller.signal })
        if (version !== generation) return
        emailEnabled.value = settings.emailEnabled
        inAppEnabled.value = settings.inAppEnabled
        loaded.value = true
    } catch (caught) {
        if (version === generation && caught.name !== 'AbortError') error.value = 'Could not load your settings. Please try again.'
    } finally {
        if (version === generation) loading.value = false
    }
}

async function save() {
    if (!session.user || saving.value || !loaded.value) return
    const version = generation
    saving.value = true
    saved.value = false
    error.value = ''
    try {
        await request('/api/me/settings/notifications', { method: 'PATCH', token: session.user.settingsCsrfToken, body: { emailEnabled: emailEnabled.value, inAppEnabled: inAppEnabled.value } })
        if (version === generation) saved.value = true
    } catch {
        if (version === generation) error.value = 'Could not save your settings. Please try again.'
    } finally {
        if (version === generation) saving.value = false
    }
}

watch(() => session.user?.id, load, { immediate: true })
watch([emailEnabled, inAppEnabled], () => { saved.value = false })
onBeforeUnmount(() => { generation++; controller?.abort() })
</script>

<template>
    <section class="settings-page">
        <span class="eyebrow muted">YOUR PREFERENCES</span>
        <h1>Settings<span class="heading-dot">.</span></h1>
        <p v-if="session.loading || loading" role="status">Loading settings...</p>
        <p v-else-if="!session.user"><RouterLink class="text-action" :to="{ name: 'login', query: { redirect: '/settings' } }">Log in</RouterLink> to manage your settings.</p>
        <template v-else>
            <p v-if="error" class="form-error" role="alert">{{ error }} <button v-if="!loaded" class="text-action" @click="load">Try again</button></p>
            <form v-if="loaded" class="settings-card" @submit.prevent="save">
                <h2>Notifications</h2>
                <p>Choose where you receive new videos from creators you follow and moderation updates about your videos and comments.</p>
                <fieldset :disabled="saving">
                    <legend class="visually-hidden">Notification channels</legend>
                    <label class="settings-checkbox"><input v-model="emailEnabled" type="checkbox"><span>Email</span></label>
                    <label class="settings-checkbox"><input v-model="inAppEnabled" type="checkbox"><span>On this site (notification bell)</span></label>
                </fieldset>
                <p class="form-help">Changes apply to new notifications. Your existing notification history stays available.</p>
                <p v-if="saved" class="success-box" role="status">Settings saved.</p>
                <button class="button button-light" :disabled="saving">{{ saving ? 'Saving...' : 'Save changes' }}</button>
            </form>
        </template>
    </section>
</template>

<style scoped>
.settings-page { max-width: 740px; margin: 0 auto; padding: 32px 16px 80px; }
.settings-card { margin-top: 24px; padding: 24px; border: 1px solid #45413a; border-radius: 12px; background: #242321; }
.settings-card p { line-height: 1.6; }
.settings-card fieldset { display: grid; gap: 18px; padding: 16px 0; border: 0; }
.settings-checkbox { display: grid; grid-template-columns: 20px minmax(0, 1fr); gap: 12px; align-items: start; cursor: pointer; }
.settings-checkbox input[type="checkbox"] { width: 18px; height: 18px; padding: 0; margin: 2px 0 0; accent-color: var(--accent); }
</style>

import { reactive } from 'vue'
import { request } from './api.js'

export const session = reactive({ user: null, loading: true })
export const features = reactive({
    videoUploadsEnabled: false,
    profileImageUploadsEnabled: false,
    passwordResetEnabled: false,
    loading: true,
})
export const player = reactive({ video: null, nextShort: null })

export async function refreshFeatures() {
    try {
        const config = await request('/api/demo')
        features.videoUploadsEnabled = config.videoUploadsEnabled === true
        features.profileImageUploadsEnabled = config.profileImageUploadsEnabled === true
        features.passwordResetEnabled = config.passwordResetEnabled === true
    } catch {
        features.videoUploadsEnabled = false
        features.profileImageUploadsEnabled = false
        features.passwordResetEnabled = false
    } finally {
        features.loading = false
    }
}

export async function refreshSession() {
    try {
        session.user = await request('/api/me')
    } catch (error) {
        session.user = null
        if (error.status !== 401) throw error
    } finally {
        session.loading = false
    }
}

export function openVideo(video) {
    if (player.video?.id !== video.id) player.video = video
}

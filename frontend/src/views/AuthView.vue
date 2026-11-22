<script setup>
import { computed, ref, watch } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowLeft, ArrowRight, CheckCircle2 } from '@lucide/vue'
import { friendlyError, request } from '../api.js'
import { features, refreshSession } from '../state.js'

const route = useRoute()
const router = useRouter()
const email = ref('')
const password = ref('')
const busy = ref(false)
const error = ref('')
const success = ref('')
const mode = computed(() => route.name)
const isPasswordRecovery = computed(() => ['forgot-password', 'reset-password'].includes(mode.value))
const labels = {
    login: {
        eyebrow: 'WELCOME BACK',
        title: 'Welcome back.',
        button: 'Log in',
    },
    register: {
        eyebrow: 'JOIN US',
        title: 'Get started.',
        button: 'Create account',
    },
    'forgot-password': {
        eyebrow: 'ACCOUNT RECOVERY',
        title: 'Reset your password.',
        button: 'Send link',
    },
    'reset-password': {
        eyebrow: 'ACCOUNT RECOVERY',
        title: 'New password.',
        button: 'Save password',
    },
}
const text = computed(() => labels[mode.value] || labels.login)

watch(
    () => route.fullPath,
    () => {
        error.value = ''
        success.value = ''
        password.value = ''
    },
)

async function submit() {
    error.value = ''
    success.value = ''
    if (['register', 'reset-password'].includes(mode.value)) {
        const bytes = new TextEncoder().encode(password.value).length
        if (bytes < 12 || bytes > 72) {
            error.value = 'Your password must be between 12 and 72 bytes.'
            return
        }
    }
    busy.value = true
    try {
        if (mode.value === 'login') {
            await request('/api/login', {
                method: 'POST',
                body: { email: email.value.trim().toLowerCase(), password: password.value },
            })
            await refreshSession()
            const next =
                typeof route.query.redirect === 'string' &&
                route.query.redirect.startsWith('/') &&
                !route.query.redirect.startsWith('//')
                    ? route.query.redirect
                    : '/'
            await router.push(next)
        } else if (mode.value === 'register') {
            const account = await request('/api/register', {
                method: 'POST',
                body: { email: email.value, password: password.value },
            })
            success.value = account.emailVerificationRequired === false
                ? 'Demo account created. You can log in now.'
                : 'Account created. Follow the link in your email to verify your address.'
        } else if (mode.value === 'forgot-password') {
            await request('/api/password-reset/request', {
                method: 'POST',
                body: { email: email.value },
            })
            success.value =
                'If the account exists and its email is verified, we will send a password reset link.'
        } else {
            if (typeof route.query.token !== 'string') {
                error.value = 'The password reset link is invalid.'
                return
            }
            await request('/api/password-reset/confirm', {
                method: 'POST',
                body: { token: route.query.token, password: password.value },
            })
            success.value = 'Password changed. You can now log in with your new password.'
        }
    } catch (caught) {
        if (mode.value === 'register' && caught.status === 409) {
            error.value = 'This email address is already registered.'
        } else if (mode.value === 'login' && caught.status === 401 && !features.loading && !features.passwordResetEnabled) {
            error.value = 'Could not log in. Check your email and password.'
        } else {
            error.value = friendlyError(caught)
        }
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <div class="auth-layout">
        <div class="auth-aside">
            <span class="eyebrow">EVERY STORY STARTS WITH YOU</span>
            <div class="auth-art"><span>K</span><i></i></div>
            <p>Your perspective.<br />Your story.<br /><span>Your K-PAC.</span></p>
            <small>A SPACE FOR PEOPLE WITH SOMETHING TO SAY.</small>
        </div>
        <div class="auth-main">
            <RouterLink class="back-link" to="/"><ArrowLeft :size="16" /> Back to catalog</RouterLink>
            <div class="auth-form-wrap">
                <span class="eyebrow muted">{{ text.eyebrow }}</span>
                <h1>{{ text.title }}</h1>
                <p v-if="isPasswordRecovery && !features.passwordResetEnabled" class="form-intro">
                    {{ features.loading ? 'Checking availability…' : 'Password reset is unavailable.' }}
                </p>
                <p v-else class="form-intro">
                    {{
                        mode === 'login'
                            ? 'Log in to share videos and connect with creators.'
                            : mode === 'register'
                              ? 'Create an account to start your story.'
                              : mode === 'forgot-password'
                                ? 'Enter your email and we will send you a reset link.'
                                : 'Choose a new password for your account.'
                    }}
                </p>
                <div v-if="success" class="success-box" role="status">
                    <CheckCircle2 :size="20" /><span>{{ success }}</span>
                </div>
                <form v-else-if="!isPasswordRecovery || features.passwordResetEnabled" class="form-stack" @submit.prevent="submit">
                    <label v-if="mode !== 'reset-password'"
                        >Email<input
                            v-model="email"
                            type="email"
                            autocomplete="email"
                            placeholder="you@example.com"
                            required
                    /></label>
                    <label v-if="mode !== 'forgot-password'"
                        >Password<input
                            v-model="password"
                            type="password"
                            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
                            placeholder="Enter your password"
                            required
                        /><small v-if="mode !== 'login'">12 to 72 bytes</small></label
                    >
                    <RouterLink v-if="mode === 'login' && features.passwordResetEnabled" class="form-subtle" to="/forgot-password"
                        >Forgot your password?</RouterLink
                    >
                    <p v-if="error" class="form-error" role="alert">{{ error }}</p>
                    <button class="button button-light form-submit" :disabled="busy">
                        {{ busy ? 'Please wait...' : text.button }} <ArrowRight :size="17" />
                    </button>
                </form>
                <p class="auth-switch" v-if="mode === 'login'">
                    New to K-PAC? <RouterLink to="/register">Create account ↗</RouterLink>
                </p>
                <p class="auth-switch" v-else>
                    Already have an account? <RouterLink to="/login">Log in ↗</RouterLink>
                </p>
            </div>
        </div>
    </div>
</template>

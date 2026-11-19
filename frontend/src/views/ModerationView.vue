<script setup>
import { ref, watch } from 'vue'
import { request } from '../api.js'
import { session } from '../state.js'
import { reportCategoryLabel } from '../reportCategories.js'

const status = ref('pending')
const sort = ref('recent')
const reports = ref([])
const page = ref(1)
const hasMore = ref(false)
const loading = ref(false)
const busy = ref(false)
const error = ref('')
const hideDialog = ref(null)
const hideTarget = ref(null)
const explanation = ref('')
let generation = 0

async function load() {
    const current = ++generation
    reports.value = []
    error.value = ''
    if (!session.user?.roles?.includes('ROLE_MODERATOR')) return
    loading.value = true
    try {
        const result = await request(`/api/moderation/reports?status=${status.value}&page=${page.value}&sort=${sort.value}`)
        if (current === generation) { reports.value = result.items; hasMore.value = result.hasMore }
    } catch {
        if (current === generation) error.value = 'Could not load reports. Please try again.'
    } finally {
        if (current === generation) loading.value = false
    }
}

watch([status, sort], () => { page.value = 1 })
watch([status, sort, page, () => session.user?.id], load, { immediate: true })

function confirmHide(report) {
    hideTarget.value = report
    explanation.value = ''
    error.value = ''
    hideDialog.value.showModal()
}

watch(() => session.user?.id, () => hideDialog.value?.close())

async function act(report, decision, reportId = report.id) {
    if (busy.value) return
    busy.value = true
    error.value = ''
    try {
        const path = decision === 'restore'
            ? `/api/moderation/content/${report.type}/${report.target_id}/restore`
            : `/api/moderation/reports/${report.type}/${reportId}`
        await request(path, { method: 'POST', token: session.user.moderationCsrfToken, ...(decision === 'restore' ? {} : { body: { decision, ...(decision === 'hide' ? { explanation: explanation.value.trim() } : {}) } }) })
        if (decision === 'hide') hideDialog.value.close()
        await load()
    } catch {
        error.value = 'Could not complete the action. Refresh and try again.'
    } finally {
        busy.value = false
    }
}
</script>

<template>
    <main class="moderation-page">
        <span class="eyebrow muted">CONTENT SAFETY</span>
        <h1>Moderation<span class="heading-dot">.</span></h1>
        <p v-if="session.loading">Checking your session...</p>
        <p v-else-if="!session.user?.roles?.includes('ROLE_MODERATOR')" role="alert">Moderator access required.</p>
        <template v-else>
            <label for="report-status">Report status</label>
            <select id="report-status" v-model="status">
                <option value="pending">Pending</option>
                <option value="hidden">Hidden</option>
                <option value="dismissed">Dismissed</option>
            </select>
            <label for="report-sort">Sort by</label>
            <select id="report-sort" v-model="sort">
                <option value="recent">Latest report</option>
                <option value="count">Most reports</option>
            </select>
            <p v-if="error" role="alert">{{ error }}</p>
            <p v-if="loading" role="status">Loading reports...</p>
            <p v-else-if="!reports.length">No reports in this category.</p>
            <article v-for="report in reports" :key="`${report.type}-${report.id}`" class="moderation-report">
                <h2>{{ report.type === 'video' ? 'Video' : 'Comment' }} #{{ report.target_id ?? 'unavailable' }}</h2>
                <p><strong>Reported content:</strong> {{ report.content }}</p>
                <p><strong>Reports:</strong> {{ report.report_count }} · Latest: {{ report.latest_report_at }}</p>
                <details>
                    <summary>View reports</summary>
                    <div v-for="item in report.reports" :key="item.id" class="report-detail">
                        <p><strong>Reason:</strong> {{ reportCategoryLabel(item.category) }}</p>
                        <p v-if="item.reason"><strong>Details:</strong> {{ item.reason }}</p>
                        <p>Reporter #{{ item.reporter_id }} · {{ item.created_at }}</p>
                        <button v-if="status === 'pending'" class="button button-light" :disabled="busy" @click="act(report, 'dismiss', item.id)">Dismiss report</button>
                    </div>
                </details>
                <RouterLink v-if="report.video_id" :to="`/video/${report.video_id}`">Open video</RouterLink>
                <div class="moderation-actions">
                    <button v-if="status === 'pending'" class="button" :disabled="busy || !report.target_id" @click="confirmHide(report)">Hide content</button>
                    <button v-if="status === 'hidden' && report.is_hidden" class="button button-light" :disabled="busy" @click="act(report, 'restore')">Restore content</button>
                </div>
            </article>
            <div class="moderation-actions">
                <button class="button" :disabled="loading || page === 1" @click="page--">Previous</button>
                <span>Page {{ page }}</span>
                <button class="button" :disabled="loading || !hasMore" @click="page++">Next</button>
            </div>
        </template>
        <dialog ref="hideDialog" class="profile-dialog" aria-labelledby="hide-heading" @click.self="!busy && hideDialog.close()">
            <div class="profile-dialog-heading"><h2 id="hide-heading">Hide content</h2><button class="icon-button" aria-label="Close" :disabled="busy" @click="hideDialog.close()">✕</button></div>
            <form class="report-form" @submit.prevent="act(hideTarget, 'hide')">
                <p>The author will be notified on the site and by email.</p>
                <label>Explanation to the author (optional)<textarea v-model="explanation" rows="4" maxlength="1000" placeholder="Explain which community guideline was violated"></textarea></label>
                <p v-if="error" role="alert">{{ error }}</p>
                <button class="button button-light" :disabled="busy">{{ busy ? 'Saving...' : 'Hide and notify author' }}</button>
            </form>
        </dialog>
    </main>
</template>

<style scoped>
.moderation-page { max-width: 900px; margin: 0 auto; padding: 2rem; }
.moderation-page select { display: block; margin: .75rem 0 1.5rem; padding: .6rem; color: inherit; background: #242321; border: 1px solid #666; border-radius: .4rem; }
.moderation-report { margin: 1rem 0; padding: 1.25rem; background: #242321; border: 1px solid #444; border-radius: .75rem; overflow-wrap: anywhere; }
.moderation-report h2 { font-size: 1.2rem; }
.moderation-actions { display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1rem; }
.report-detail { padding: .75rem 0; border-bottom: 1px solid #444; }
</style>

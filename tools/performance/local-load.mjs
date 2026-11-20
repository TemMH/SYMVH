import { performance } from 'node:perf_hooks'
import { setTimeout as sleep } from 'node:timers/promises'

const [scenario, input] = process.argv.slice(2)
const origin = new URL(process.env.PERF_ORIGIN || 'http://127.0.0.1:8000')
const validOrigin = origin.protocol === 'http:' && ['127.0.0.1', 'localhost', '[::1]'].includes(origin.hostname)
if (!validOrigin || !['catalog', 'video'].includes(scenario) ||
    (scenario === 'video' && !/^[1-9]\d*$/.test(input ?? ''))) {
    console.error('Usage: node tools/performance/local-load.mjs catalog | video <public-video-id>')
    process.exit(1)
}

const video = scenario === 'video'
const concurrency = video ? 50 : 10
const seconds = Number(process.env.PERF_SECONDS ?? 8)
if (!Number.isInteger(seconds) || seconds < 1 || seconds > 120) {
    console.error('PERF_SECONDS must be an integer between 1 and 120')
    process.exit(1)
}
const url = new URL(video ? `/api/catalog/videos/${input}/play` : '/api/catalog/videos', origin)
const chunkSize = 256 * 1024
const runId = process.env.PERF_RUN_ID
if (runId && !/^[a-zA-Z0-9-]{1,48}$/.test(runId)) {
    console.error('PERF_RUN_ID must contain 1–48 letters, digits or hyphens')
    process.exit(1)
}
let fileSize = 0

async function read(range, recordTiming = false) {
    const start = performance.now()
    const headers = video ? { Range: range } : {}
    if (runId && recordTiming) headers['X-Kpac-Perf'] = runId
    const response = await fetch(url, {
        signal: AbortSignal.timeout(5000),
        redirect: 'error',
        headers,
    })
    if (response.status !== (video ? 206 : 200)) {
        await response.body?.cancel()
        throw new Error(`HTTP ${response.status}`)
    }
    if (video) {
        const data = await response.arrayBuffer()
        const match = /^bytes (\d+)-(\d+)\/(\d+)$/.exec(response.headers.get('content-range') ?? '')
        const [, from, to] = /^bytes=(\d+)-(\d+)$/.exec(range)
        if (!match || Number(match[1]) !== Number(from) ||
            Number(match[2]) !== Math.min(Number(to), Number(match[3]) - 1) ||
            data.byteLength !== Number(match[2]) - Number(match[1]) + 1 ||
            !response.headers.get('content-type')?.startsWith('video/mp4')) {
            throw new Error('Invalid video range response')
        }
        fileSize = Number(match[3])
        return { ms: performance.now() - start, bytes: data.byteLength }
    }
    const body = await response.text()
    const page = JSON.parse(body)
    if (!Array.isArray(page.items) || !Object.hasOwn(page, 'nextBefore')) {
        throw new Error('Invalid catalog response')
    }
    return { ms: performance.now() - start, bytes: Buffer.byteLength(body) }
}

try {
    for (let i = 0; i < 10; i++) await read('bytes=0-0')
} catch (error) {
    console.error(`Warm-up failed: ${error.message}`)
    process.exit(1)
}

const latencies = []
const errors = {}
let bytes = 0
const start = performance.now()
await Promise.all(Array.from({ length: concurrency }, async () => {
    let offset = 0
    do {
        try {
            const range = video ? `bytes=${offset}-${Math.min(offset + chunkSize, fileSize) - 1}` : undefined
            const result = await read(range, true)
            latencies.push(result.ms)
            bytes += result.bytes
            if (video) offset = (offset + result.bytes) % fileSize
        } catch (error) {
            errors[error.message] = (errors[error.message] ?? 0) + 1
        }
        // Model periodic video reads and bound requests against a slow or failing service.
        await sleep(video ? 1000 : 25)
    } while (performance.now() - start < seconds * 1000)
}))

latencies.sort((a, b) => a - b)
const percentile = p => Number(latencies[Math.ceil(p * latencies.length) - 1]?.toFixed(1)) || null
const elapsed = (performance.now() - start) / 1000
console.log(JSON.stringify({
    scenario, concurrency, seconds: Number(elapsed.toFixed(2)), successes: latencies.length, errors,
    requestsPerSecond: Number((latencies.length / elapsed).toFixed(1)),
    p50Ms: percentile(0.50), p95Ms: percentile(0.95), p99Ms: percentile(0.99),
    transferredMiB: Number((bytes / 1024 ** 2).toFixed(2)),
    ...(video ? { fileSizeBytes: fileSize } : {}),
}, null, 2))
if (Object.keys(errors).length || !latencies.length) process.exitCode = 1

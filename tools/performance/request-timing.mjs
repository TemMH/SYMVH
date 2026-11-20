import { createInterface } from 'node:readline'

const runId = process.argv[2]
if (!/^[a-zA-Z0-9-]{1,48}$/.test(runId ?? '')) {
    console.error('Pass the same run ID used in PERF_RUN_ID')
    process.exit(1)
}

const groups = { catalog: [], video: [] }
for await (const line of createInterface({ input: process.stdin, crlfDelay: Infinity })) {
    const match = line.match(/KPAC_TIMING (\{[^\r\n]*?\})/)
    if (!match) continue
    const sample = JSON.parse(match[1])
    if (sample.runId === runId && Object.hasOwn(groups, sample.scenario)) {
        groups[sample.scenario].push(sample)
    }
}

function percentiles(samples, field) {
    const values = samples.map(sample => sample[field]).sort((a, b) => a - b)
    const at = fraction => values[Math.ceil(values.length * fraction) - 1]
    return { p50: at(0.5), p95: at(0.95) }
}

const report = {}
for (const [scenario, samples] of Object.entries(groups)) {
    if (!samples.length) continue
    const longerBeforePhp = samples.filter(sample => sample.beforePhpMs > sample.phpToHeadersMs).length
    report[scenario] = {
        samples: samples.length,
        beforePhpMs: percentiles(samples, 'beforePhpMs'),
        phpToHeadersMs: percentiles(samples, 'phpToHeadersMs'),
        longerBeforePhpPercent: Math.round(longerBeforePhp / samples.length * 100),
    }
}

if (!Object.keys(report).length) {
    console.error(`No PHP-FPM timings found for ${runId}`)
    process.exit(1)
}
console.log(JSON.stringify(report, null, 2))

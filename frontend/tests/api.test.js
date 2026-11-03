import test from 'node:test'
import assert from 'node:assert/strict'
import { ApiError, friendlyError, request } from '../src/api.js'

test('request sends JSON and CSRF token with the session', async () => {
    const originalFetch = globalThis.fetch
    try {
        globalThis.fetch = async (path, options) => {
            assert.equal(path, '/api/example')
            assert.equal(options.method, 'POST')
            assert.equal(options.headers['X-CSRF-Token'], 'token')
            assert.equal(options.headers['Content-Type'], 'application/json')
            assert.equal(options.credentials, 'same-origin')
            assert.deepEqual(JSON.parse(options.body), { title: 'Видео' })
            return new Response('{"ok":true}', { status: 200 })
        }
        assert.deepEqual(
            await request('/api/example', {
                method: 'POST',
                token: 'token',
                body: { title: 'Видео' },
            }),
            { ok: true },
        )
    } finally {
        globalThis.fetch = originalFetch
    }
})

test('request exposes HTTP failures to the interface', async () => {
    const originalFetch = globalThis.fetch
    try {
        globalThis.fetch = async () => new Response('{"error":"Not found"}', { status: 404 })
        await assert.rejects(
            request('/api/missing'),
            (error) => error instanceof ApiError && error.status === 404,
        )
        assert.match(friendlyError(new ApiError(429, 'limited')), /attempts/)
    } finally {
        globalThis.fetch = originalFetch
    }
})

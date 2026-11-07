import test from 'node:test'
import assert from 'node:assert/strict'
import { advancePlayback } from '../src/playbackProgress.js'

const base = { duration: 60, paused: false, seeking: false, playbackRate: 1 }
test('counts played time without counting pauses or seeks', () => {
    let state = { playedSeconds: 0, lastPosition: null }
    for (let i = 0; i <= 5; i++) state = advancePlayback(state, { ...base, position: i })
    assert.equal(state.playedSeconds, 5)
    state = advancePlayback(state, { ...base, position: 40, seeking: true })
    state = advancePlayback(state, { ...base, position: 40, paused: true })
    assert.equal(state.playedSeconds, 5)
    for (let i = 41; i <= 45; i++) state = advancePlayback(state, { ...base, position: i })
    assert.equal(state.reached, true)
})
test('counts real playback time at half speed and shorter videos', () => {
    let state = { playedSeconds: 0, lastPosition: null }
    for (let i = 0; i <= 10; i++) state = advancePlayback(state, { ...base, position: i / 2, playbackRate: 0.5 })
    assert.equal(state.reached, true)
    state = { playedSeconds: 4.4, lastPosition: 4.4 }
    state = advancePlayback(state, { ...base, duration: 5, position: 4.6 })
    assert.equal(state.reached, true)
})

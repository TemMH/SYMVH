export function advancePlayback(state, { position, duration, paused, seeking, playbackRate }) {
    if (seeking) return { ...state, lastPosition: null, reached: false }
    let playedSeconds = state.playedSeconds
    if (!paused && state.lastPosition !== null) {
        const elapsed = position - state.lastPosition
        if (elapsed > 0 && elapsed < 2) playedSeconds += elapsed / Math.max(playbackRate, 0.01)
    }
    const threshold = Number.isFinite(duration) && duration < 10 ? duration * 0.9 : 10
    return { playedSeconds, lastPosition: position, reached: threshold > 0 && playedSeconds >= threshold }
}

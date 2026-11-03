export class ApiError extends Error {
    constructor(status, message) {
        super(message)
        this.name = 'ApiError'
        this.status = status
    }
}

export async function request(path, { method = 'GET', body, token, signal } = {}) {
    const headers = { Accept: 'application/json' }
    let payload = body
    if (body !== undefined && !(body instanceof FormData)) {
        headers['Content-Type'] = 'application/json'
        payload = JSON.stringify(body)
    }
    if (token) headers['X-CSRF-Token'] = token

    const response = await fetch(path, {
        method,
        headers,
        body: payload,
        signal,
        credentials: 'same-origin',
    })
    const data = await response.json().catch(() => ({}))
    if (!response.ok)
        throw new ApiError(response.status, data.error || data.message || 'Request failed')
    return data
}

export function friendlyError(error) {
    if (error.status === 401) return 'Could not log in. Check your credentials and verify your email.'
    if (error.status === 403) return 'Your session has changed. Refresh the page and try again.'
    if (error.status === 409) return 'This action is currently unavailable.'
    if (error.status === 413) return 'The file is too large.'
    if (error.status === 422) return 'Check the fields and the selected file.'
    if (error.status === 429) return 'Too many attempts. Please try again later.'
    return 'The request failed. Please try again.'
}

export function uploadVideo(body, token, onProgress) {
    return new Promise((resolve, reject) => {
        const xhr = new XMLHttpRequest()
        xhr.open('POST', '/api/videos')
        xhr.setRequestHeader('Accept', 'application/json')
        xhr.setRequestHeader('X-CSRF-Token', token)
        xhr.upload.onprogress = (event) => {
            if (event.lengthComputable) onProgress(Math.round((event.loaded / event.total) * 100))
        }
        xhr.onerror = () => reject(new ApiError(0, 'Network error'))
        xhr.onload = () => {
            let data = {}
            try {
                data = JSON.parse(xhr.responseText)
            } catch {
                /* Server returned a non-JSON error. */
            }
            if (xhr.status >= 200 && xhr.status < 300) resolve(data)
            else reject(new ApiError(xhr.status, data.error || 'Upload failed'))
        }
        xhr.send(body)
    })
}

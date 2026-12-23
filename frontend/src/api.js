function csrfFromCookie() {
  const item = document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))
  return item ? decodeURIComponent(item.slice('XSRF-TOKEN='.length)) : null
}

async function csrfFor(method) {
  if (!['POST', 'PUT', 'PATCH', 'DELETE'].includes(method)) return null
  // Refresh for each mutation so a stale browser cookie cannot outlive its session.
  const response = await fetch('/api/csrf', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
  if (!response.ok) throw new Error('无法建立安全会话，请刷新页面重试')
  const token = csrfFromCookie()
  if (!token) throw new Error('安全会话未建立，请刷新页面重试')
  return token
}

export async function api(path, options = {}) {
  const method = (options.method || 'GET').toUpperCase()
  const csrf = await csrfFor(method)
  const response = await fetch(path, {
    credentials: 'same-origin',
    ...options,
    headers: {
      Accept: 'application/json',
      ...(options.body ? { 'Content-Type': 'application/json' } : {}),
      ...(csrf ? { 'X-XSRF-TOKEN': csrf } : {}),
      ...(options.headers || {}),
    },
  })
  const result = await response.json().catch(() => null)
  if (!response.ok || result?.code !== 0) {
    throw new Error(result?.msg || '请求失败，请稍后再试')
  }
  return result.data
}

export function userApi(path, options = {}) {
  const token = sessionStorage.getItem('maxvpn_user_token')
  return api(path, {
    ...options,
    headers: { ...(token ? { Authorization: `Bearer ${token}` } : {}), ...(options.headers || {}) },
  })
}

export function jsonBody(value) {
  return JSON.stringify(value)
}

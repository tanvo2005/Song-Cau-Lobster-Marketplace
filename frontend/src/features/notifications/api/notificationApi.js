import { httpClient } from '../../../lib/httpClient'

export async function fetchNotifications({ unreadOnly = false, page = 1, perPage = 20 } = {}) {
  const params = new URLSearchParams()
  if (unreadOnly) {
    params.set('unread', '1')
  }
  params.set('page', String(page))
  params.set('per_page', String(perPage))
  return httpClient.get(`/api/v1/notifications?${params.toString()}`)
}

export async function fetchUnreadNotificationCount() {
  const res = await httpClient.get('/api/v1/notifications/unread-count')
  return Number(res?.data?.unread_count ?? 0)
}

export async function markNotificationRead(id) {
  return httpClient.post(`/api/v1/notifications/${encodeURIComponent(String(id))}/read`, {})
}

export async function markAllNotificationsRead() {
  return httpClient.post('/api/v1/notifications/read-all', {})
}

import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
  markAllNotificationsRead,
  markNotificationRead,
} from '../notificationApi'

const BASE = 'http://localhost:8000/api/v1'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

describe('notificationApi URL & contract tests (real httpClient + fetch mock, all 4 functions)', () => {
  let fetchSpy

  beforeEach(() => {
    setToken('notif-contract-token')
    fetchSpy = vi.spyOn(globalThis, 'fetch')
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('calls exact single-/api/v1 URLs with expected method, query, body, and return values', async () => {
    fetchSpy
      .mockResolvedValueOnce(jsonResponse({ data: [{ id: 'uuid-1' }], meta: { total: 1 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { unread_count: 3 } }))
      .mockResolvedValueOnce(jsonResponse({ data: { id: 'uuid-1', is_read: true } }))
      .mockResolvedValueOnce(jsonResponse({ data: { marked_count: 3 } }))

    const listRes = await fetchNotifications({ unreadOnly: true, page: 2, perPage: 8 })
    expect(listRes.data).toEqual([{ id: 'uuid-1' }])
    expect(fetchSpy.mock.calls[0][0]).toBe(`${BASE}/notifications?unread=1&page=2&per_page=8`)
    expect(fetchSpy.mock.calls[0][1].method).toBe('GET')

    const unreadCount = await fetchUnreadNotificationCount()
    expect(unreadCount).toBe(3)
    expect(fetchSpy.mock.calls[1][0]).toBe(`${BASE}/notifications/unread-count`)
    expect(fetchSpy.mock.calls[1][1].method).toBe('GET')

    const readRes = await markNotificationRead('uuid-1')
    expect(readRes.data.is_read).toBe(true)
    expect(fetchSpy.mock.calls[2][0]).toBe(`${BASE}/notifications/uuid-1/read`)
    expect(fetchSpy.mock.calls[2][1].method).toBe('POST')

    const allRes = await markAllNotificationsRead()
    expect(allRes.data.marked_count).toBe(3)
    expect(fetchSpy.mock.calls[3][0]).toBe(`${BASE}/notifications/read-all`)
    expect(fetchSpy.mock.calls[3][1].method).toBe('POST')
  })
})

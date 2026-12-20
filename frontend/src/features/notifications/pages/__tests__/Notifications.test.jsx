import { MemoryRouter, Route, Routes, useLocation } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, setToken } from '../../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute } from '../../../auth'
import { NotificationBell, NotificationsPage } from '../../index'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function PathProbe() {
  const { pathname } = useLocation()
  return <p data-testid="current-path">{pathname}</p>
}

const MOCK_NOTIFICATIONS = [
  {
    id: 'uuid-1',
    type: 'order.created',
    title: 'Đơn hàng mới được khởi tạo',
    body: 'Đơn hàng ORD-20261221-0001 vừa được tạo.',
    action_url: '/ho-nuoi/don-hang/1',
    is_read: false,
    read_at: null,
    created_at: '2026-12-22T09:00:00Z',
  },
  {
    id: 'uuid-2',
    type: 'rfq.created',
    title: 'Yêu cầu báo giá mới',
    body: 'Bạn nhận được RFQ mới.',
    action_url: '/ho-nuoi/rfq/1',
    is_read: true,
    read_at: '2026-12-22T08:30:00Z',
    created_at: '2026-12-22T08:00:00Z',
  },
]

describe('Notifications UI (S6-09)', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  afterEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('NotificationBell shows unread badge, toggles with keyboard Escape, and marks read on item click', async () => {
    const user = userEvent.setup()
    setToken('notif-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/notifications/unread-count')) {
        return Promise.resolve(jsonResponse({ data: { unread_count: 1 } }))
      }
      if (url.includes('/api/v1/notifications/uuid-1/read') && init?.method === 'POST') {
        return Promise.resolve(jsonResponse({ data: { ...MOCK_NOTIFICATIONS[0], is_read: true } }))
      }
      if (url.includes('/api/v1/notifications')) {
        return Promise.resolve(jsonResponse({ data: MOCK_NOTIFICATIONS, meta: { current_page: 1, last_page: 1, total: 2 } }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    render(
      <MemoryRouter initialEntries={['/']}>
        <NotificationBell autoFetch />
        <Routes>
          <Route path="*" element={<PathProbe />} />
        </Routes>
      </MemoryRouter>,
    )

    const bell = await screen.findByRole('button', { name: /thông báo, 1 chưa đọc/i })
    await user.click(bell)
    expect(bell).toHaveAttribute('aria-expanded', 'true')

    await waitFor(() => {
      expect(screen.getByText('Đơn hàng mới được khởi tạo')).toBeInTheDocument()
    })
    expect(screen.getByText('Chưa đọc')).toBeInTheDocument()

    // Escape closes dropdown
    await user.keyboard('{Escape}')
    expect(bell).toHaveAttribute('aria-expanded', 'false')

    // Re-open and click unread item -> marks read & navigates
    await user.click(bell)
    await user.click(await screen.findByText('Đơn hàng mới được khởi tạo'))

    await waitFor(() => {
      expect(screen.getByTestId('current-path')).toHaveTextContent('/ho-nuoi/don-hang/1')
    })
  })

  it('NotificationsPage filters unread and marks all notifications as read', async () => {
    const user = userEvent.setup()
    setToken('notif-token')
    let items = MOCK_NOTIFICATIONS.map((n) => ({ ...n }))

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/api/v1/me')) {
        return Promise.resolve(
          jsonResponse({
            data: {
              user: { id: 10, full_name: 'Hộ nuôi Test', role: { code: 'FARMER', name: 'Hộ nuôi' } },
              trader_profile: null,
            },
          }),
        )
      }
      if (url.includes('/api/v1/notifications/read-all') && init?.method === 'POST') {
        items = items.map((n) => ({ ...n, is_read: true }))
        return Promise.resolve(jsonResponse({ message: 'Đã đánh dấu tất cả thông báo là đã đọc.', data: { marked_count: 1 } }))
      }
      if (url.includes('/api/v1/notifications')) {
        const unreadOnly = url.includes('unread=1')
        const filtered = unreadOnly ? items.filter((n) => !n.is_read) : items
        return Promise.resolve(jsonResponse({ data: filtered, meta: { current_page: 1, last_page: 1, total: filtered.length } }))
      }
      return Promise.resolve(jsonResponse({}, 404))
    })

    render(
      <MemoryRouter initialEntries={['/thong-bao']}>
        <AuthProvider>
          <Routes>
            <Route element={<ProtectedRoute />}>
              <Route path="/thong-bao" element={<NotificationsPage />} />
            </Route>
          </Routes>
        </AuthProvider>
      </MemoryRouter>,
    )

    expect(await screen.findByRole('heading', { level: 1, name: 'Thông báo' })).toBeInTheDocument()
    await waitFor(() => {
      expect(screen.getByText('Đơn hàng mới được khởi tạo')).toBeInTheDocument()
      expect(screen.getByText('Yêu cầu báo giá mới')).toBeInTheDocument()
    })

    // Filter unread
    await user.click(screen.getByRole('tab', { name: 'Chưa đọc' }))
    await waitFor(() => {
      expect(screen.queryByText('Yêu cầu báo giá mới')).not.toBeInTheDocument()
      expect(screen.getByText('Đơn hàng mới được khởi tạo')).toBeInTheDocument()
    })

    // Mark all read -> empty unread tab
    await user.click(screen.getByRole('button', { name: /đánh dấu tất cả đã đọc/i }))
    await waitFor(() => {
      expect(screen.getByText(/không có thông báo/i)).toBeInTheDocument()
    })
  })
})

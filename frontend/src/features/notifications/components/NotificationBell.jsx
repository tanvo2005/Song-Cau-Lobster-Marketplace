import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Bell } from 'lucide-react'
import {
  fetchNotifications,
  fetchUnreadNotificationCount,
  markAllNotificationsRead,
  markNotificationRead,
} from '../api/notificationApi'
import '../notifications.css'

function formatTime(iso) {
  if (!iso) return ''
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  return new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d)
}

export function NotificationBell({ autoFetch = false, onNavigate = null }) {
  const [isOpen, setIsOpen] = useState(false)
  const [unreadCount, setUnreadCount] = useState(0)
  const [items, setItems] = useState([])
  const [loading, setLoading] = useState(false)
  const [error, setError] = useState('')
  const wrapperRef = useRef(null)
  const buttonRef = useRef(null)
  const navigate = useNavigate()

  const refreshUnreadCount = useCallback(async () => {
    try {
      const count = await fetchUnreadNotificationCount()
      setUnreadCount(count)
    } catch {
      // Im lặng để không làm gián đoạn header khi lỗi mạng tạm thời
    }
  }, [])

  const loadDropdownItems = useCallback(async () => {
    setLoading(true)
    setError('')
    try {
      const [listRes, count] = await Promise.all([
        fetchNotifications({ page: 1, perPage: 8 }),
        fetchUnreadNotificationCount().catch(() => unreadCount),
      ])
      setItems(Array.isArray(listRes?.data) ? listRes.data : [])
      setUnreadCount(count)
    } catch (err) {
      setError(err?.message || 'Không thể tải thông báo.')
    } finally {
      setLoading(false)
    }
  }, [unreadCount])

  useEffect(() => {
    if (autoFetch) {
      refreshUnreadCount()
    }
  }, [autoFetch, refreshUnreadCount])

  useEffect(() => {
    if (!isOpen) return undefined

    function handleKeyDown(e) {
      if (e.key === 'Escape') {
        setIsOpen(false)
        buttonRef.current?.focus()
      }
    }

    function handleClickOutside(e) {
      if (wrapperRef.current && !wrapperRef.current.contains(e.target)) {
        setIsOpen(false)
      }
    }

    document.addEventListener('keydown', handleKeyDown)
    document.addEventListener('mousedown', handleClickOutside)
    return () => {
      document.removeEventListener('keydown', handleKeyDown)
      document.removeEventListener('mousedown', handleClickOutside)
    }
  }, [isOpen])

  function handleToggle() {
    const next = !isOpen
    setIsOpen(next)
    if (next) {
      loadDropdownItems()
    }
  }

  async function handleItemClick(item) {
    if (!item.is_read) {
      try {
        await markNotificationRead(item.id)
        setUnreadCount((c) => Math.max(0, c - 1))
        setItems((prev) => prev.map((x) => (x.id === item.id ? { ...x, is_read: true } : x)))
      } catch {
        // Bỏ qua lỗi cục bộ để vẫn điều hướng
      }
    }
    setIsOpen(false)
    onNavigate?.()
    navigate(item.action_url || '/thong-bao')
  }

  async function handleMarkAll() {
    try {
      await markAllNotificationsRead()
      setUnreadCount(0)
      setItems((prev) => prev.map((x) => ({ ...x, is_read: true })))
    } catch {
      setError('Không thể cập nhật trạng thái thông báo.')
    }
  }

  const badgeLabel = unreadCount > 99 ? '99+' : String(unreadCount)
  const ariaLabel = unreadCount > 0 ? `Thông báo, ${unreadCount} chưa đọc` : 'Thông báo'

  return (
    <div className="notif-bell" ref={wrapperRef}>
      <button
        ref={buttonRef}
        type="button"
        className="notif-bell__trigger"
        aria-label={ariaLabel}
        aria-expanded={isOpen}
        aria-haspopup="true"
        onClick={handleToggle}
      >
        <Bell size={18} aria-hidden="true" focusable="false" />
        {unreadCount > 0 ? (
          <span className="notif-bell__badge" aria-hidden="true">
            {badgeLabel}
          </span>
        ) : null}
      </button>

      {isOpen ? (
        <div className="notif-bell__dropdown" role="region" aria-label="Danh sách thông báo gần đây">
          <div className="notif-bell__header">
            <p className="notif-bell__title">Thông báo</p>
            {items.some((x) => !x.is_read) ? (
              <button type="button" className="notif-bell__mark-all" onClick={handleMarkAll}>
                Đánh dấu tất cả đã đọc
              </button>
            ) : null}
          </div>

          {loading ? (
            <p className="notif-item__body" style={{ padding: 'var(--space-4)' }} role="status">
              Đang tải thông báo...
            </p>
          ) : error ? (
            <p className="farm-error-text" style={{ padding: 'var(--space-4)' }} role="alert">
              {error}
            </p>
          ) : items.length === 0 ? (
            <p className="notif-item__body" style={{ padding: 'var(--space-4)' }}>
              Bạn chưa có thông báo nào.
            </p>
          ) : (
            <ul className="notif-bell__list">
              {items.map((item) => (
                <li key={item.id}>
                  <button
                    type="button"
                    className={`notif-item${item.is_read ? '' : ' notif-item--unread'}`}
                    onClick={() => handleItemClick(item)}
                  >
                    <div className="notif-item__top">
                      <p className="notif-item__title">{item.title}</p>
                      {!item.is_read ? <span className="notif-item__pill">Chưa đọc</span> : null}
                    </div>
                    <p className="notif-item__body">{item.body}</p>
                    <p className="notif-item__time">{formatTime(item.created_at)}</p>
                  </button>
                </li>
              ))}
            </ul>
          )}

          <div className="notif-bell__footer">
            <Link
              className="notif-bell__all-link"
              to="/thong-bao"
              onClick={() => {
                setIsOpen(false)
                onNavigate?.()
              }}
            >
              Xem tất cả thông báo
            </Link>
          </div>
        </div>
      ) : null}
    </div>
  )
}

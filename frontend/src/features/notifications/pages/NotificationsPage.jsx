import { useCallback, useEffect, useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { CheckCheck, RefreshCw } from 'lucide-react'
import {
  fetchNotifications,
  markAllNotificationsRead,
  markNotificationRead,
} from '../api/notificationApi'
import '../../farm/farm.css'
import '../notifications.css'

function formatFullTime(iso) {
  if (!iso) return '—'
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return String(iso)
  return new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d)
}

export function NotificationsPage() {
  const [tab, setTab] = useState('all')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [markingAll, setMarkingAll] = useState(false)
  const navigate = useNavigate()

  const loadList = useCallback(async (activeTab, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetchNotifications({
        unreadOnly: activeTab === 'unread',
        page: targetPage,
        perPage: 20,
      })
      setItems(Array.isArray(res?.data) ? res.data : [])
      setMeta(res?.meta || { current_page: targetPage, last_page: 1, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách thông báo.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadList(tab, page)
  }, [tab, page, loadList])

  async function handleMarkAllRead() {
    if (markingAll) return
    setMarkingAll(true)
    try {
      await markAllNotificationsRead()
      await loadList(tab, 1)
      setPage(1)
    } catch (err) {
      setError(err?.message || 'Không thể đánh dấu tất cả thông báo là đã đọc.')
    } finally {
      setMarkingAll(false)
    }
  }

  async function handleSelectNotification(item) {
    if (!item.is_read) {
      try {
        await markNotificationRead(item.id)
        setItems((prev) => prev.map((x) => (x.id === item.id ? { ...x, is_read: true } : x)))
      } catch {
        // Tiếp tục điều hướng nếu đã có link
      }
    }
    if (item.action_url) {
      navigate(item.action_url)
    }
  }

  return (
    <section className="notif-page" aria-label="Thông báo hệ thống">
      <div className="page-container notif-page__inner">
        <header className="farm-page-header">
          <div className="farm-page-header__text">
            <h1 className="farm-page-header__title">Thông báo</h1>
            <p className="farm-page-header__subtitle">
              Cập nhật mới nhất về yêu cầu báo giá, thương lượng, đơn hàng và yêu cầu mua B2C.
            </p>
          </div>
          <div className="farm-page-header__action">
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              disabled={markingAll}
              onClick={handleMarkAllRead}
            >
              <CheckCheck size={16} aria-hidden="true" focusable="false" />
              <span>{markingAll ? 'Đang cập nhật...' : 'Đánh dấu tất cả đã đọc'}</span>
            </button>
          </div>
        </header>

        <div className="farm-filter-bar" role="tablist" aria-label="Bộ lọc thông báo">
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'all'}
            className={`farm-btn farm-btn--sm ${tab === 'all' ? 'farm-btn--secondary' : 'farm-btn--ghost'}`}
            onClick={() => {
              setTab('all')
              setPage(1)
            }}
          >
            Tất cả
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={tab === 'unread'}
            className={`farm-btn farm-btn--sm ${tab === 'unread' ? 'farm-btn--secondary' : 'farm-btn--ghost'}`}
            onClick={() => {
              setTab('unread')
              setPage(1)
            }}
          >
            Chưa đọc
          </button>
        </div>

        {loading ? (
          <div className="farm-card" role="status">
            <p className="farm-card__desc">Đang tải thông báo...</p>
          </div>
        ) : error ? (
          <div className="farm-card" role="alert">
            <p className="farm-error-text">{error}</p>
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              onClick={() => loadList(tab, page)}
            >
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Không có thông báo</h2>
            <p className="farm-card__desc">
              {tab === 'unread'
                ? 'Bạn đã đọc toàn bộ thông báo.'
                : 'Hiện chưa có thông báo nào được ghi nhận cho tài khoản của bạn.'}
            </p>
          </div>
        ) : (
          <>
            <div className="farm-card" style={{ padding: 0, overflow: 'hidden' }}>
              <ul style={{ margin: 0, padding: 0, listStyle: 'none' }}>
                {items.map((item) => (
                  <li key={item.id}>
                    <button
                      type="button"
                      className={`notif-item${item.is_read ? '' : ' notif-item--unread'}`}
                      onClick={() => handleSelectNotification(item)}
                    >
                      <div className="notif-item__top">
                        <p className="notif-item__title">{item.title}</p>
                        {!item.is_read ? <span className="notif-item__pill">Chưa đọc</span> : null}
                      </div>
                      <p className="notif-item__body">{item.body}</p>
                      <p className="notif-item__time">{formatFullTime(item.created_at)}</p>
                    </button>
                  </li>
                ))}
              </ul>
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--sm"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-table__sub">
                  Trang {meta.current_page} / {meta.last_page}
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--sm"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </>
        )}
      </div>
    </section>
  )
}

import { useCallback, useEffect, useRef, useState } from 'react'
import { RefreshCw, X } from 'lucide-react'
import { useAuth } from '../../auth'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { fetchAdminUsers, lockAdminUser, unlockAdminUser } from '../api/adminApi'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'
import { ADMIN_USER_STATUS_META } from '../constants/adminConstants'

export function AdminUsersPage() {
  const { user: currentUser } = useAuth()
  const [qInput, setQInput] = useState('')
  const [roleInput, setRoleInput] = useState('')
  const [statusInput, setStatusInput] = useState('')
  const [applied, setApplied] = useState({ q: '', role: '', status: '' })
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [successMsg, setSuccessMsg] = useState('')

  const [lockTarget, setLockTarget] = useState(null)
  const [lockReason, setLockReason] = useState('')
  const [lockError, setLockError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const dialogRef = useRef(null)
  const reasonRef = useRef(null)

  const loadUsers = useCallback(async (filters, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetchAdminUsers({ ...filters, page: targetPage, perPage: 20 })
      setItems(Array.isArray(res?.data) ? res.data : [])
      setMeta(res?.meta || { current_page: targetPage, last_page: 1, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách người dùng.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadUsers(applied, page)
  }, [applied, page, loadUsers])

  useDialogFocusTrap({
    isOpen: lockTarget !== null,
    containerRef: dialogRef,
    initialFocusRef: reasonRef,
    onClose: () => {
      if (!submitting) setLockTarget(null)
    },
  })

  function handleFilterSubmit(e) {
    e.preventDefault()
    setPage(1)
    setApplied({ q: qInput.trim(), role: roleInput, status: statusInput })
  }

  async function handleConfirmLock(e) {
    e.preventDefault()
    if (!lockTarget || submitting) return
    const trimmed = lockReason.trim()
    if (trimmed.length < 5 || trimmed.length > 255) {
      setLockError('Lý do khóa tài khoản cần tối thiểu 5 ký tự và tối đa 255 ký tự.')
      reasonRef.current?.focus()
      return
    }
    setLockError('')
    setSubmitting(true)
    setSuccessMsg('')
    try {
      await lockAdminUser(lockTarget.id, trimmed)
      setLockTarget(null)
      setLockReason('')
      setSuccessMsg(`Đã khóa tài khoản ${lockTarget.full_name} và thu hồi toàn bộ phiên đăng nhập.`)
      await loadUsers(applied, page)
    } catch (err) {
      setLockError(err?.message || 'Không thể khóa tài khoản.')
    } finally {
      setSubmitting(false)
    }
  }

  async function handleUnlock(target) {
    setSuccessMsg('')
    setError('')
    try {
      await unlockAdminUser(target.id)
      setSuccessMsg(`Đã mở khóa tài khoản ${target.full_name}.`)
      await loadUsers(applied, page)
    } catch (err) {
      setError(err?.message || 'Không thể mở khóa tài khoản.')
    }
  }

  return (
    <AdminWorkspaceLayout
      activeNavId="users"
      pageTitle="Quản lý người dùng"
      pageSubtitle="Tra cứu tài khoản theo vai trò, trạng thái và thực hiện khóa / mở khóa kèm lý do."
      breadcrumbLabel="Người dùng"
    >
      <div className="farm-stack">
        <form className="farm-card farm-stack" onSubmit={handleFilterSubmit}>
          <div className="admin-kv-grid">
            <div className="farm-field">
              <label htmlFor="admin-user-q" className="farm-field__label">
                Tìm tên, email hoặc SĐT
              </label>
              <input
                id="admin-user-q"
                type="text"
                className="farm-input"
                value={qInput}
                onChange={(e) => setQInput(e.target.value)}
                placeholder="Nhập từ khóa..."
              />
            </div>

            <div className="farm-field">
              <label htmlFor="admin-user-role" className="farm-field__label">
                Vai trò
              </label>
              <select
                id="admin-user-role"
                className="farm-input"
                value={roleInput}
                onChange={(e) => setRoleInput(e.target.value)}
              >
                <option value="">Tất cả vai trò</option>
                <option value="FARMER">Hộ nuôi</option>
                <option value="TRADER">Thương lái</option>
                <option value="CUSTOMER">Khách hàng cá nhân</option>
                <option value="ADMIN">Quản trị viên</option>
              </select>
            </div>

            <div className="farm-field">
              <label htmlFor="admin-user-status" className="farm-field__label">
                Trạng thái
              </label>
              <select
                id="admin-user-status"
                className="farm-input"
                value={statusInput}
                onChange={(e) => setStatusInput(e.target.value)}
              >
                <option value="">Tất cả trạng thái</option>
                <option value="active">Đang hoạt động</option>
                <option value="pending">Chờ kích hoạt</option>
                <option value="locked">Đã bị khóa</option>
              </select>
            </div>
          </div>

          <div className="farm-modal__actions">
            <button type="submit" className="farm-btn farm-btn--primary farm-btn--compact">
              Lọc người dùng
            </button>
          </div>
        </form>

        {successMsg ? (
          <p className="farm-alert--success" role="status">
            {successMsg}
          </p>
        ) : null}

        {loading ? (
          <div className="farm-card" role="status">
            <p className="farm-card__desc">Đang tải danh sách người dùng...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={() => loadUsers(applied, page)}
              >
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Không tìm thấy tài khoản</h2>
            <p className="farm-card__desc">Không có tài khoản nào khớp bộ lọc hiện tại.</p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Họ tên & Email</th>
                    <th>SĐT</th>
                    <th>Vai trò</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const badge = ADMIN_USER_STATUS_META[item.status] || ADMIN_USER_STATUS_META.active
                    const isSelf = currentUser?.id === item.id
                    return (
                      <tr key={item.id}>
                        <td>
                          <p className="farm-table__title">{item.full_name}</p>
                          <p className="farm-table__sub">{item.email}</p>
                        </td>
                        <td>{item.phone || '—'}</td>
                        <td>{item.role?.name || item.role?.code || '—'}</td>
                        <td>
                          <StatusBadge label={badge.label} tone={badge.tone} icon={badge.icon} />
                          {item.locked_reason ? (
                            <p className="farm-table__sub">Lý do: {item.locked_reason}</p>
                          ) : null}
                        </td>
                        <td>
                          {isSelf ? (
                            <span className="farm-table__sub">Tài khoản hiện tại</span>
                          ) : item.status === 'locked' ? (
                            <button
                              type="button"
                              className="farm-btn farm-btn--sm farm-btn--secondary"
                              onClick={() => handleUnlock(item)}
                            >
                              Mở khóa
                            </button>
                          ) : (
                            <button
                              type="button"
                              className="farm-btn farm-btn--sm farm-btn--danger"
                              onClick={() => {
                                setLockTarget(item)
                                setLockReason('')
                                setLockError('')
                              }}
                            >
                              Khóa tài khoản
                            </button>
                          )}
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((item) => {
                const badge = ADMIN_USER_STATUS_META[item.status] || ADMIN_USER_STATUS_META.active
                const isSelf = currentUser?.id === item.id
                return (
                  <article key={item.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <div>
                        <p className="farm-table__title">{item.full_name}</p>
                        <p className="farm-table__sub">{item.email}</p>
                      </div>
                      <StatusBadge label={badge.label} tone={badge.tone} icon={badge.icon} />
                    </div>
                    <p className="farm-table__sub">
                      {item.role?.name || item.role?.code} · {item.phone || '—'}
                    </p>
                    {isSelf ? (
                      <span className="farm-table__sub">Tài khoản hiện tại</span>
                    ) : item.status === 'locked' ? (
                      <button
                        type="button"
                        className="farm-btn farm-btn--sm farm-btn--secondary"
                        onClick={() => handleUnlock(item)}
                      >
                        Mở khóa
                      </button>
                    ) : (
                      <button
                        type="button"
                        className="farm-btn farm-btn--sm farm-btn--danger"
                        onClick={() => {
                          setLockTarget(item)
                          setLockReason('')
                          setLockError('')
                        }}
                      >
                        Khóa tài khoản
                      </button>
                    )}
                  </article>
                )
              })}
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

      {lockTarget ? (
        <div className="farm-modal-backdrop" role="presentation">
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-lock-title"
          >
            <div className="farm-modal__header">
              <h2 id="admin-lock-title" className="farm-card__title">
                Khóa tài khoản {lockTarget.full_name}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng"
                disabled={submitting}
                onClick={() => setLockTarget(null)}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <div className="farm-modal__body">
              <div className="farm-info-box">
                <p className="farm-table__sub">
                  Cảnh báo: Toàn bộ phiên đăng nhập của tài khoản này sẽ bị thu hồi ngay lập tức sau khi khóa.
                </p>
              </div>
              <form className="farm-form" onSubmit={handleConfirmLock} noValidate>
                <div className="farm-field">
                  <label className="farm-label" htmlFor="admin-lock-reason">
                    Lý do khóa tài khoản <span aria-hidden="true">*</span>
                  </label>
                  <textarea
                    ref={reasonRef}
                    id="admin-lock-reason"
                    rows={3}
                    className="farm-textarea"
                    value={lockReason}
                    onChange={(e) => setLockReason(e.target.value)}
                    placeholder="Nhập lý do cụ thể (tối thiểu 5 ký tự)..."
                    disabled={submitting}
                    maxLength={255}
                  />
                  {lockError ? <p className="farm-error-text">{lockError}</p> : null}
                </div>
                <div className="farm-modal__actions">
                  <button
                    type="button"
                    className="farm-btn farm-btn--secondary"
                    disabled={submitting}
                    onClick={() => setLockTarget(null)}
                  >
                    Hủy
                  </button>
                  <button type="submit" className="farm-btn farm-btn--danger" disabled={submitting}>
                    {submitting ? 'Đang khóa...' : 'Xác nhận khóa'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      ) : null}
    </AdminWorkspaceLayout>
  )
}

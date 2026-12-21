import { useCallback, useEffect, useRef, useState } from 'react'
import { CheckCircle2, RefreshCw, X } from 'lucide-react'
import { formatQuantityKg, formatQuantityNumber } from '../../../lib/quantityFormat'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import {
  fetchAdminSupplyListingDetail,
  fetchAdminSupplyListings,
  moderateAdminSupplyListing,
} from '../api/adminApi'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'
import {
  ADMIN_LISTING_STATUS_META,
  formatAdminDateTime,
  formatAdminVnd,
  LISTING_MODERATION_TABS,
  LISTING_REVIEW_ACTION_LABELS,
} from '../constants/adminConstants'

export function AdminListingModerationPage() {
  const [statusFilter, setStatusFilter] = useState('pending_review')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [feedback, setFeedback] = useState('')

  const [selectedDetail, setSelectedDetail] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState('')
  const [reason, setReason] = useState('')
  const [reasonError, setReasonError] = useState('')
  const [submittingAction, setSubmittingAction] = useState('')

  const dialogRef = useRef(null)
  const closeBtnRef = useRef(null)
  const reasonInputRef = useRef(null)

  const loadListings = useCallback(async (targetStatus, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const response = await fetchAdminSupplyListings({
        status: targetStatus,
        page: targetPage,
        perPage: 20,
      })
      setItems(Array.isArray(response?.data) ? response.data : [])
      setMeta(response?.meta || { current_page: targetPage, last_page: 1, per_page: 20, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải hàng đợi kiểm duyệt tin đăng.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadListings(statusFilter, page)
  }, [statusFilter, page, loadListings])

  const closeModal = useCallback(() => {
    if (submittingAction) {
      return
    }
    setSelectedDetail(null)
    setDetailError('')
    setReason('')
    setReasonError('')
  }, [submittingAction])

  useDialogFocusTrap({
    isOpen: selectedDetail !== null || detailLoading,
    containerRef: dialogRef,
    initialFocusRef: closeBtnRef,
    onClose: closeModal,
  })

  async function handleOpenDetail(listingId) {
    setDetailLoading(true)
    setDetailError('')
    setReason('')
    setReasonError('')
    try {
      const detail = await fetchAdminSupplyListingDetail(listingId)
      setSelectedDetail(detail)
    } catch (err) {
      setDetailError(err?.message || 'Không thể tải chi tiết tin đăng.')
    } finally {
      setDetailLoading(false)
    }
  }

  async function handleAction(action, requireReason) {
    if (!selectedDetail || submittingAction) {
      return
    }
    const trimmed = reason.trim()
    if (requireReason && trimmed.length < 5) {
      setReasonError('Vui lòng nhập lý do kiểm duyệt tối thiểu 5 ký tự.')
      reasonInputRef.current?.focus()
      return
    }
    if (trimmed.length > 500) {
      setReasonError('Lý do kiểm duyệt không được vượt quá 500 ký tự.')
      reasonInputRef.current?.focus()
      return
    }

    setSubmittingAction(action)
    setReasonError('')
    setDetailError('')
    try {
      const res = await moderateAdminSupplyListing(selectedDetail.id, action, trimmed || null)
      setFeedback(res?.message || 'Cập nhật trạng thái kiểm duyệt thành công.')
      setSelectedDetail(null)
      setReason('')
      await loadListings(statusFilter, page)
    } catch (err) {
      setDetailError(err?.message || 'Không thể thực hiện thao tác kiểm duyệt.')
    } finally {
      setSubmittingAction('')
    }
  }

  return (
    <AdminWorkspaceLayout
      activeNavId="moderation"
      pageTitle="Kiểm duyệt tin đăng nguồn cung"
      pageSubtitle="Phê duyệt, từ chối, ẩn hoặc gỡ ẩn tin đăng để đảm bảo nguồn cung công khai minh bạch."
      breadcrumbLabel="Kiểm duyệt tin"
    >
      <div className="farm-stack">
        {feedback ? (
          <div className="farm-alert farm-alert--success" role="status">
            <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
            <span>{feedback}</span>
          </div>
        ) : null}

        <div className="farm-filter-bar" role="tablist" aria-label="Lọc trạng thái tin đăng">
          {LISTING_MODERATION_TABS.map((tab) => {
            const isActive = statusFilter === tab.id
            return (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={isActive}
                className={`farm-btn farm-btn--compact ${isActive ? 'farm-btn--primary' : 'farm-btn--secondary'}`}
                onClick={() => {
                  setStatusFilter(tab.id)
                  setPage(1)
                }}
              >
                {tab.label}
              </button>
            )
          })}
        </div>

        {loading ? (
          <div className="farm-card" aria-busy="true">
            <p className="farm-muted">Đang tải danh sách tin đăng...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={() => loadListings(statusFilter, page)}
              >
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Chưa có tin đăng phù hợp</h2>
            <p className="farm-muted">Hiện chưa có tin đăng nguồn cung nào thuộc trạng thái đang chọn.</p>
          </div>
        ) : (
          <div className="farm-stack">
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th scope="col">Tin đăng</th>
                    <th scope="col">Hộ nuôi & Khu vực</th>
                    <th scope="col">Còn lại / Dự kiến</th>
                    <th scope="col">Giá tham khảo</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const statusMeta = ADMIN_LISTING_STATUS_META[item.status] || {
                      label: item.status,
                      tone: 'neutral',
                      icon: 'fileQuestion',
                    }
                    return (
                      <tr key={item.id}>
                        <td>
                          <strong>{item.title}</strong>
                          <div className="farm-muted">
                            {item.species?.name || '—'}
                            {item.size_grade?.name ? ` · ${item.size_grade.name}` : ''}
                          </div>
                        </td>
                        <td>
                          <div>{item.farm?.name || '—'}</div>
                          <div className="farm-muted">{item.area?.name || '—'}</div>
                        </td>
                        <td>
                          {formatQuantityNumber(item.available_quantity_kg)} / {formatQuantityKg(item.expected_quantity_kg)}
                        </td>
                        <td className="admin-price">{formatAdminVnd(item.reference_price)}</td>
                        <td>
                          <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                        </td>
                        <td>
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => handleOpenDetail(item.id)}
                          >
                            {item.status === 'pending_review' ? 'Xem & kiểm duyệt' : 'Xem chi tiết'}
                          </button>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((item) => {
                const statusMeta = ADMIN_LISTING_STATUS_META[item.status] || {
                  label: item.status,
                  tone: 'neutral',
                  icon: 'fileQuestion',
                }
                return (
                  <article key={item.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <div>
                        <h2 className="farm-card__title">{item.title}</h2>
                        <p className="farm-muted">
                          {item.farm?.name || '—'} · {item.area?.name || '—'}
                        </p>
                      </div>
                      <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                    </div>
                    <p>
                      Còn lại: <strong>{formatQuantityKg(item.available_quantity_kg)}</strong> · Giá tham khảo:{' '}
                      <span className="admin-price">{formatAdminVnd(item.reference_price)}</span>
                    </p>
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary"
                      onClick={() => handleOpenDetail(item.id)}
                    >
                      {item.status === 'pending_review' ? 'Xem & kiểm duyệt' : 'Xem chi tiết'}
                    </button>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-muted">
                  Trang {meta.current_page} / {meta.last_page} ({meta.total} tin)
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </div>
        )}
      </div>

      {selectedDetail !== null || detailLoading ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(event) => {
            if (event.target === event.currentTarget) {
              closeModal()
            }
          }}
        >
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-listing-modal-title"
          >
            <div className="farm-modal__header">
              <h2 id="admin-listing-modal-title" className="farm-card__title">
                {selectedDetail ? `Tin #${selectedDetail.id} — ${selectedDetail.title}` : 'Đang tải chi tiết tin...'}
              </h2>
              <button
                ref={closeBtnRef}
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng chi tiết tin đăng"
                onClick={closeModal}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            {detailLoading ? (
              <p className="farm-muted">Đang tải thông tin tin đăng...</p>
            ) : selectedDetail ? (
              <div className="farm-stack">
                {detailError ? (
                  <p className="farm-error-text" role="alert">
                    {detailError}
                  </p>
                ) : null}

                <div className="admin-kv-grid">
                  <div>
                    <span className="farm-muted">Hộ nuôi</span>
                    <div>
                      <strong>{selectedDetail.farm?.name || '—'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Khu vực</span>
                    <div>
                      <strong>{selectedDetail.area?.name || '—'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Số lượng còn lại</span>
                    <div>
                      <strong>
                        {formatQuantityNumber(selectedDetail.available_quantity_kg)} /{' '}
                        {formatQuantityKg(selectedDetail.expected_quantity_kg)}
                      </strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Giá tham khảo</span>
                    <div className="admin-price">{formatAdminVnd(selectedDetail.reference_price)}</div>
                  </div>
                </div>

                {selectedDetail.description ? <p>{selectedDetail.description}</p> : null}

                {Array.isArray(selectedDetail.images) && selectedDetail.images.length > 0 ? (
                  <div className="farm-filter-bar">
                    {selectedDetail.images.map((img) => (
                      <img
                        key={img.id}
                        src={img.url}
                        alt={`Ảnh nguồn cung ${selectedDetail.title}`}
                        className="admin-thumb"
                      />
                    ))}
                  </div>
                ) : null}

                {Array.isArray(selectedDetail.reviews) && selectedDetail.reviews.length > 0 ? (
                  <div className="farm-stack">
                    <h3 className="farm-field__label">Lịch sử kiểm duyệt</h3>
                    <ul className="admin-timeline">
                      {selectedDetail.reviews.map((rev) => (
                        <li key={rev.id} className="admin-timeline__item">
                          <div>
                            <strong>{LISTING_REVIEW_ACTION_LABELS[rev.action] || rev.action}</strong> ·{' '}
                            <span className="farm-muted">{formatAdminDateTime(rev.created_at)}</span>
                          </div>
                          {rev.reason ? <p>{rev.reason}</p> : null}
                        </li>
                      ))}
                    </ul>
                  </div>
                ) : null}

                {['pending_review', 'open', 'sold_out', 'hidden'].includes(selectedDetail.status) ? (
                  <div className="farm-stack">
                    <div className="farm-field">
                      <label htmlFor="admin-listing-reason" className="farm-field__label">
                        Lý do kiểm duyệt (bắt buộc 5–500 ký tự khi từ chối hoặc ẩn)
                      </label>
                      <textarea
                        ref={reasonInputRef}
                        id="admin-listing-reason"
                        className="farm-input"
                        rows={3}
                        maxLength={500}
                        value={reason}
                        onChange={(event) => {
                          setReason(event.target.value)
                          if (reasonError) {
                            setReasonError('')
                          }
                        }}
                        aria-invalid={Boolean(reasonError)}
                      />
                      {reasonError ? (
                        <p className="farm-error-text" role="alert">
                          {reasonError}
                        </p>
                      ) : null}
                    </div>

                    <div className="farm-modal__actions">
                      {selectedDetail.status === 'pending_review' ? (
                        <>
                          <button
                            type="button"
                            className="farm-btn farm-btn--danger"
                            disabled={Boolean(submittingAction)}
                            onClick={() => handleAction('reject', true)}
                          >
                            {submittingAction === 'reject' ? 'Đang xử lý...' : 'Từ chối tin'}
                          </button>
                          <button
                            type="button"
                            className="farm-btn farm-btn--primary"
                            disabled={Boolean(submittingAction)}
                            onClick={() => handleAction('approve', false)}
                          >
                            {submittingAction === 'approve' ? 'Đang xử lý...' : 'Duyệt tin'}
                          </button>
                        </>
                      ) : null}

                      {selectedDetail.status === 'open' || selectedDetail.status === 'sold_out' ? (
                        <button
                          type="button"
                          className="farm-btn farm-btn--danger"
                          disabled={Boolean(submittingAction)}
                          onClick={() => handleAction('hide', true)}
                        >
                          {submittingAction === 'hide' ? 'Đang xử lý...' : 'Ẩn tin đăng'}
                        </button>
                      ) : null}

                      {selectedDetail.status === 'hidden' ? (
                        <button
                          type="button"
                          className="farm-btn farm-btn--primary"
                          disabled={Boolean(submittingAction)}
                          onClick={() => handleAction('unhide', false)}
                        >
                          {submittingAction === 'unhide' ? 'Đang xử lý...' : 'Gỡ ẩn tin'}
                        </button>
                      ) : null}
                    </div>
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      ) : null}
    </AdminWorkspaceLayout>
  )
}

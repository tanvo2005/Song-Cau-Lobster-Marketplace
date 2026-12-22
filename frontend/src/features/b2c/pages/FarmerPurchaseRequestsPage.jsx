import { useCallback, useEffect, useRef, useState } from 'react'
import { RefreshCw, X } from 'lucide-react'
import { formatQuantityKg } from '../../../lib/quantityFormat'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import {
  closePurchaseRequest,
  fetchPurchaseRequests,
  markPurchaseRequestViewed,
  respondPurchaseRequest,
} from '../api/purchaseRequestApi'
import { B2C_STATUS_META, B2C_STATUS_TABS, formatB2cDateTime } from '../constants/b2cConstants'

export function FarmerPurchaseRequestsPage() {
  const [statusFilter, setStatusFilter] = useState('')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [successMsg, setSuccessMsg] = useState('')

  const [respondTarget, setRespondTarget] = useState(null)
  const [responseNote, setResponseNote] = useState('')
  const [noteError, setNoteError] = useState('')
  const [submitting, setSubmitting] = useState(false)

  const dialogRef = useRef(null)
  const textareaRef = useRef(null)

  const loadData = useCallback(async (status, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetchPurchaseRequests({ status, page: targetPage, perPage: 20 })
      setItems(Array.isArray(res?.data) ? res.data : [])
      setMeta(res?.meta || { current_page: targetPage, last_page: 1, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách yêu cầu mua hàng B2C.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadData(statusFilter, page)
  }, [statusFilter, page, loadData])

  useDialogFocusTrap({
    isOpen: respondTarget !== null,
    containerRef: dialogRef,
    initialFocusRef: textareaRef,
    onClose: () => {
      if (!submitting) setRespondTarget(null)
    },
  })

  function openRespondModal(item) {
    setRespondTarget(item)
    setResponseNote(item.response_note || '')
    setNoteError('')
    if (item.status === 'new') {
      markPurchaseRequestViewed(item.id).catch(() => {})
    }
  }

  async function handleRespondSubmit(event) {
    event.preventDefault()
    if (!respondTarget || submitting) return
    const trimmed = responseNote.trim()
    if (trimmed.length < 5) {
      setNoteError('Nội dung phản hồi cần tối thiểu 5 ký tự.')
      textareaRef.current?.focus()
      return
    }
    setNoteError('')
    setSubmitting(true)
    setSuccessMsg('')
    try {
      await respondPurchaseRequest(respondTarget.id, trimmed)
      setRespondTarget(null)
      setSuccessMsg('Đã gửi phản hồi cho khách hàng thành công.')
      await loadData(statusFilter, page)
    } catch (err) {
      setNoteError(err?.message || 'Không thể gửi phản hồi.')
    } finally {
      setSubmitting(false)
    }
  }

  async function handleCloseRequest(item) {
    setSuccessMsg('')
    try {
      await closePurchaseRequest(item.id)
      setSuccessMsg(`Đã đóng yêu cầu ${item.code}.`)
      await loadData(statusFilter, page)
    } catch (err) {
      setError(err?.message || 'Không thể đóng yêu cầu mua hàng.')
    }
  }

  return (
    <FarmerWorkspaceLayout
      activeNavId="b2c"
      pageTitle="Yêu cầu mua hàng B2C"
      pageSubtitle="Tiếp nhận và phản hồi trực tiếp nhu cầu mua lẻ từ khách hàng cá nhân."
      breadcrumbLabel="Yêu cầu mua B2C"
    >
      <div className="farm-stack">
        <div className="farm-filter-bar" role="tablist" aria-label="Lọc trạng thái yêu cầu mua B2C">
          {B2C_STATUS_TABS.map((tab) => (
            <button
              key={tab.id || 'all'}
              type="button"
              role="tab"
              aria-selected={statusFilter === tab.id}
              className={`farm-btn farm-btn--sm ${statusFilter === tab.id ? 'farm-btn--secondary' : 'farm-btn--ghost'}`}
              onClick={() => {
                setStatusFilter(tab.id)
                setPage(1)
              }}
            >
              {tab.label}
            </button>
          ))}
        </div>

        {successMsg ? (
          <p className="farm-alert--success" role="status">
            {successMsg}
          </p>
        ) : null}

        {loading ? (
          <div className="farm-card" role="status">
            <p className="farm-card__desc">Đang tải yêu cầu mua hàng B2C...</p>
          </div>
        ) : error ? (
          <div className="farm-card" role="alert">
            <p className="farm-error-text">{error}</p>
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              onClick={() => loadData(statusFilter, page)}
            >
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Chưa có yêu cầu mua hàng B2C</h2>
            <p className="farm-card__desc">Chưa có khách hàng cá nhân gửi yêu cầu mua phù hợp với bộ lọc hiện tại.</p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã yêu cầu</th>
                    <th>Khách hàng & Liên hệ</th>
                    <th>Tin nguồn cung</th>
                    <th>Số lượng</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const badge = B2C_STATUS_META[item.status] || B2C_STATUS_META.new
                    const canRespond = item.status === 'new' || item.status === 'viewed' || item.status === 'responded'
                    return (
                      <tr key={item.id}>
                        <td>
                          <p className="farm-table__title">{item.code}</p>
                          <p className="farm-table__sub">{formatB2cDateTime(item.created_at)}</p>
                        </td>
                        <td>
                          <p className="farm-table__title">{item.contact_name}</p>
                          <p className="farm-table__sub">{item.contact_phone}</p>
                          {item.note ? <p className="farm-table__sub">Ghi chú: {item.note}</p> : null}
                        </td>
                        <td>{item.listing?.title || 'Tin nguồn cung'}</td>
                        <td className="tabular-nums">{formatQuantityKg(item.quantity_kg)}</td>
                        <td>
                          <StatusBadge label={badge.label} tone={badge.tone} icon={badge.icon} />
                        </td>
                        <td>
                          {canRespond ? (
                            <div className="farm-actions-inline">
                              <button
                                type="button"
                                className="farm-btn farm-btn--sm farm-btn--primary"
                                onClick={() => openRespondModal(item)}
                              >
                                Phản hồi
                              </button>
                              <button
                                type="button"
                                className="farm-btn farm-btn--sm farm-btn--secondary"
                                onClick={() => handleCloseRequest(item)}
                              >
                                Đóng
                              </button>
                            </div>
                          ) : (
                            <span className="farm-table__sub">—</span>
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
                const badge = B2C_STATUS_META[item.status] || B2C_STATUS_META.new
                const canRespond = item.status === 'new' || item.status === 'viewed' || item.status === 'responded'
                return (
                  <article key={item.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <div>
                        <p className="farm-table__title">{item.code}</p>
                        <p className="farm-table__sub">{formatB2cDateTime(item.created_at)}</p>
                      </div>
                      <StatusBadge label={badge.label} tone={badge.tone} icon={badge.icon} />
                    </div>
                    <p className="farm-card__desc">
                      <strong>{item.contact_name}</strong> · {item.contact_phone}
                    </p>
                    <p className="farm-card__desc tabular-nums">
                      {item.listing?.title || 'Tin nguồn cung'} · {formatQuantityKg(item.quantity_kg)}
                    </p>
                    {item.note ? <p className="farm-table__sub">Ghi chú: {item.note}</p> : null}
                    {canRespond ? (
                      <div className="farm-actions-inline">
                        <button
                          type="button"
                          className="farm-btn farm-btn--sm farm-btn--primary"
                          onClick={() => openRespondModal(item)}
                        >
                          Phản hồi
                        </button>
                        <button
                          type="button"
                          className="farm-btn farm-btn--sm farm-btn--secondary"
                          onClick={() => handleCloseRequest(item)}
                        >
                          Đóng
                        </button>
                      </div>
                    ) : null}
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

      {respondTarget ? (
        <div className="farm-modal-backdrop" role="presentation">
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="b2c-respond-title"
          >
            <div className="farm-modal__header">
              <h2 id="b2c-respond-title" className="farm-card__title">
                Phản hồi yêu cầu {respondTarget.code}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng"
                disabled={submitting}
                onClick={() => setRespondTarget(null)}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <div className="farm-modal__body">
              <form className="farm-form" onSubmit={handleRespondSubmit} noValidate>
                <div className="farm-field">
                  <label className="farm-label" htmlFor="b2c-response-note">
                    Nội dung phản hồi tới khách hàng <span aria-hidden="true">*</span>
                  </label>
                  <textarea
                    ref={textareaRef}
                    id="b2c-response-note"
                    rows={4}
                    className="farm-textarea"
                    value={responseNote}
                    onChange={(e) => setResponseNote(e.target.value)}
                    placeholder="VD: Tôm đang còn hàng tươi sống, anh/chị liên hệ giờ giao nhận tại bến..."
                    disabled={submitting}
                    maxLength={1000}
                  />
                  {noteError ? <p className="farm-error-text">{noteError}</p> : null}
                </div>
                <div className="farm-modal__actions">
                  <button
                    type="button"
                    className="farm-btn farm-btn--secondary"
                    disabled={submitting}
                    onClick={() => setRespondTarget(null)}
                  >
                    Hủy
                  </button>
                  <button type="submit" className="farm-btn farm-btn--primary" disabled={submitting}>
                    {submitting ? 'Đang gửi...' : 'Gửi phản hồi'}
                  </button>
                </div>
              </form>
            </div>
          </div>
        </div>
      ) : null}
    </FarmerWorkspaceLayout>
  )
}

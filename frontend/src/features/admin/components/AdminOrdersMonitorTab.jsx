import { useCallback, useEffect, useRef, useState } from 'react'
import { RefreshCw, X } from 'lucide-react'
import { formatQuantityKg } from '../../../lib/quantityFormat'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { fetchAdminOrderDetail, fetchAdminOrders } from '../api/adminApi'
import {
  ADMIN_ORDER_STATUS_META,
  ADMIN_PAYMENT_STATUS_META,
  ADMIN_SETTLEMENT_STATUS_META,
  formatAdminDateTime,
  formatAdminVnd,
} from '../constants/adminConstants'

export function AdminOrdersMonitorTab() {
  const [codeInput, setCodeInput] = useState('')
  const [orderStatusInput, setOrderStatusInput] = useState('')
  const [applied, setApplied] = useState({ code: '', orderStatus: '' })
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [detail, setDetail] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState('')

  const dialogRef = useRef(null)
  const closeBtnRef = useRef(null)

  const loadOrders = useCallback(async (filters, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetchAdminOrders({ ...filters, page: targetPage, perPage: 20 })
      setItems(Array.isArray(res?.data) ? res.data : [])
      setMeta(res?.meta || { current_page: targetPage, last_page: 1, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách đơn hàng.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadOrders(applied, page)
  }, [applied, page, loadOrders])

  const closeDetail = useCallback(() => {
    setDetail(null)
    setDetailError('')
  }, [])

  useDialogFocusTrap({
    isOpen: detail !== null || detailLoading,
    containerRef: dialogRef,
    initialFocusRef: closeBtnRef,
    onClose: closeDetail,
  })

  async function handleOpenDetail(orderId) {
    setDetailLoading(true)
    setDetailError('')
    try {
      const data = await fetchAdminOrderDetail(orderId)
      setDetail(data)
    } catch (err) {
      setDetailError(err?.message || 'Không thể tải chi tiết đơn hàng.')
    } finally {
      setDetailLoading(false)
    }
  }

  return (
    <div className="farm-stack">
      <form
        className="farm-card farm-stack"
        onSubmit={(e) => {
          e.preventDefault()
          setPage(1)
          setApplied({ code: codeInput.trim(), orderStatus: orderStatusInput })
        }}
      >
        <div className="admin-kv-grid">
          <div className="farm-field">
            <label htmlFor="admin-order-code" className="farm-field__label">
              Tìm mã đơn hàng
            </label>
            <input
              id="admin-order-code"
              type="text"
              className="farm-input"
              value={codeInput}
              onChange={(e) => setCodeInput(e.target.value)}
              placeholder="VD: ORD-20261221"
            />
          </div>
          <div className="farm-field">
            <label htmlFor="admin-order-status" className="farm-field__label">
              Trạng thái đơn
            </label>
            <select
              id="admin-order-status"
              className="farm-input"
              value={orderStatusInput}
              onChange={(e) => setOrderStatusInput(e.target.value)}
            >
              <option value="">Tất cả trạng thái</option>
              {Object.entries(ADMIN_ORDER_STATUS_META).map(([k, v]) => (
                <option key={k} value={k}>
                  {v.label}
                </option>
              ))}
            </select>
          </div>
        </div>
        <div className="farm-modal__actions">
          <button type="submit" className="farm-btn farm-btn--primary farm-btn--compact">
            Áp dụng lọc
          </button>
        </div>
      </form>

      {loading ? (
        <div className="farm-card" role="status">
          <p className="farm-muted">Đang tải danh sách đơn hàng...</p>
        </div>
      ) : error ? (
        <div className="farm-card farm-stack" role="alert">
          <p className="farm-error-text">{error}</p>
          <div>
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              onClick={() => loadOrders(applied, page)}
            >
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        </div>
      ) : items.length === 0 ? (
        <div className="farm-card">
          <h2 className="farm-card__title">Chưa có đơn hàng nào</h2>
          <p className="farm-muted">Không tìm thấy đơn hàng phù hợp với bộ lọc hiện tại.</p>
        </div>
      ) : (
        <>
          <div className="farm-table-wrap">
            <table className="farm-table">
              <thead>
                <tr>
                  <th>Mã đơn</th>
                  <th>Hộ nuôi & Thương lái</th>
                  <th>Giá trị dự kiến</th>
                  <th>Đơn hàng</th>
                  <th>Đối soát</th>
                  <th>Thanh toán</th>
                  <th>Thao tác</th>
                </tr>
              </thead>
              <tbody>
                {items.map((item) => {
                  const ord = ADMIN_ORDER_STATUS_META[item.order_status] || ADMIN_ORDER_STATUS_META.pending_confirmation
                  const set = ADMIN_SETTLEMENT_STATUS_META[item.settlement_status] || ADMIN_SETTLEMENT_STATUS_META.not_started
                  const pay = ADMIN_PAYMENT_STATUS_META[item.payment_status] || ADMIN_PAYMENT_STATUS_META.unpaid
                  return (
                    <tr key={item.id}>
                      <td><strong>{item.code}</strong></td>
                      <td>
                        <div>{item.seller_farm_name}</div>
                        <div className="farm-muted">{item.buyer_display_name}</div>
                      </td>
                      <td className="tabular-nums">{formatAdminVnd(item.estimated_total_vnd)}</td>
                      <td><StatusBadge label={ord.label} tone={ord.tone} icon={ord.icon} /></td>
                      <td><StatusBadge label={set.label} tone={set.tone} icon={set.icon} /></td>
                      <td><StatusBadge label={pay.label} tone={pay.tone} icon={pay.icon} /></td>
                      <td>
                        <button
                          type="button"
                          className="farm-btn farm-btn--secondary farm-btn--sm"
                          onClick={() => handleOpenDetail(item.id)}
                        >
                          Xem chi tiết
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
              const ord = ADMIN_ORDER_STATUS_META[item.order_status] || ADMIN_ORDER_STATUS_META.pending_confirmation
              const pay = ADMIN_PAYMENT_STATUS_META[item.payment_status] || ADMIN_PAYMENT_STATUS_META.unpaid
              return (
                <article key={item.id} className="farm-card farm-stack">
                  <div className="farm-card__header">
                    <strong>{item.code}</strong>
                    <StatusBadge label={ord.label} tone={ord.tone} icon={ord.icon} />
                  </div>
                  <p className="farm-muted">
                    {item.seller_farm_name} · {item.buyer_display_name}
                  </p>
                  <div className="farm-actions-inline">
                    <StatusBadge label={pay.label} tone={pay.tone} icon={pay.icon} />
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary farm-btn--sm"
                      onClick={() => handleOpenDetail(item.id)}
                    >
                      Xem chi tiết
                    </button>
                  </div>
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
              <span className="farm-muted">Trang {meta.current_page} / {meta.last_page}</span>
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

      {detail !== null || detailLoading ? (
        <div className="farm-modal-backdrop" role="presentation" onClick={(e) => { if (e.target === e.currentTarget) closeDetail() }}>
          <div ref={dialogRef} className="farm-modal farm-modal--wide" role="dialog" aria-modal="true" aria-labelledby="admin-order-detail-title">
            <div className="farm-modal__header">
              <h2 id="admin-order-detail-title" className="farm-card__title">
                {detail ? `Chi tiết đơn hàng ${detail.code}` : 'Đang tải chi tiết đơn hàng...'}
              </h2>
              <button ref={closeBtnRef} type="button" className="farm-icon-btn" aria-label="Đóng" onClick={closeDetail}>
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <div className="farm-modal__body">
              {detailLoading ? (
                <p className="farm-muted">Đang tải chi tiết...</p>
              ) : detailError ? (
                <p className="farm-error-text" role="alert">{detailError}</p>
              ) : detail ? (
                <div className="farm-stack">
                  <div className="admin-kv-grid">
                    <div>
                      <p className="farm-muted">Hộ nuôi</p>
                      <p><strong>{detail.seller_farm_name}</strong></p>
                    </div>
                    <div>
                      <p className="farm-muted">Thương lái</p>
                      <p><strong>{detail.buyer_display_name}</strong></p>
                    </div>
                    <div>
                      <p className="farm-muted">Khối lượng thỏa thuận</p>
                      <p className="tabular-nums"><strong>{formatQuantityKg(detail.agreed_quantity_kg)}</strong></p>
                    </div>
                    <div>
                      <p className="farm-muted">Giá trị dự kiến</p>
                      <p className="tabular-nums"><strong>{formatAdminVnd(detail.estimated_total_vnd)}</strong></p>
                    </div>
                  </div>
                  {detail.settlement ? (
                    <div className="farm-info-box">
                      <p className="farm-table__title">Đối soát thực tế (Phiên bản #{detail.settlement.revision_no})</p>
                      <p className="farm-table__sub tabular-nums">
                        Cân thực tế: {formatQuantityKg(detail.settlement.actual_weight_kg)} · Thành tiền cuối: {formatAdminVnd(detail.settlement.final_amount)}
                      </p>
                    </div>
                  ) : null}
                  {Array.isArray(detail.events) && detail.events.length > 0 ? (
                    <ul className="admin-timeline">
                      {detail.events.map((ev) => (
                        <li key={ev.id} className="admin-timeline__item">
                          <strong>{ev.event_type}</strong>
                          <span className="farm-muted">{formatAdminDateTime(ev.created_at)}</span>
                        </li>
                      ))}
                    </ul>
                  ) : null}
                </div>
              ) : null}
            </div>
          </div>
        </div>
      ) : null}
    </div>
  )
}

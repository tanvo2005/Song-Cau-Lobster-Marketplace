import { useCallback, useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { RefreshCw, X } from 'lucide-react'
import { formatQuantityKg } from '../../../lib/quantityFormat'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { cancelPurchaseRequest, fetchPurchaseRequests } from '../api/purchaseRequestApi'
import { CustomerWorkspaceLayout } from '../components/CustomerWorkspaceLayout'
import { B2C_STATUS_META, B2C_STATUS_TABS, formatB2cDateTime } from '../constants/b2cConstants'

export function CustomerPurchaseRequestsPage() {
  const [statusFilter, setStatusFilter] = useState('')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')
  const [successMsg, setSuccessMsg] = useState('')
  const [cancelTarget, setCancelTarget] = useState(null)
  const [cancelling, setCancelling] = useState(false)

  const dialogRef = useRef(null)
  const confirmBtnRef = useRef(null)

  const loadData = useCallback(async (status, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const res = await fetchPurchaseRequests({ status, page: targetPage, perPage: 20 })
      setItems(Array.isArray(res?.data) ? res.data : [])
      setMeta(res?.meta || { current_page: targetPage, last_page: 1, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách yêu cầu mua hàng.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadData(statusFilter, page)
  }, [statusFilter, page, loadData])

  useDialogFocusTrap({
    isOpen: cancelTarget !== null,
    containerRef: dialogRef,
    initialFocusRef: confirmBtnRef,
    onClose: () => {
      if (!cancelling) setCancelTarget(null)
    },
  })

  async function handleConfirmCancel() {
    if (!cancelTarget || cancelling) return
    setCancelling(true)
    setSuccessMsg('')
    try {
      await cancelPurchaseRequest(cancelTarget.id)
      setCancelTarget(null)
      setSuccessMsg('Đã hủy yêu cầu mua hàng thành công.')
      await loadData(statusFilter, page)
    } catch (err) {
      setError(err?.message || 'Không thể hủy yêu cầu mua hàng.')
      setCancelTarget(null)
    } finally {
      setCancelling(false)
    }
  }

  return (
    <CustomerWorkspaceLayout
      activeNavId="requests"
      pageTitle="Yêu cầu mua hàng của tôi"
      pageSubtitle="Theo dõi các yêu cầu mua lẻ đã gửi trực tiếp tới hộ nuôi tôm hùm Sông Cầu."
      breadcrumbLabel="Yêu cầu mua của tôi"
      headerAction={
        <Link className="farm-btn farm-btn--primary" to="/nguon-cung">
          Khám phá nguồn cung
        </Link>
      }
    >
      <div className="farm-stack">
        <div className="farm-filter-bar" role="tablist" aria-label="Lọc trạng thái yêu cầu mua">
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
            <p className="farm-card__desc">Đang tải danh sách yêu cầu mua hàng...</p>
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
            <h2 className="farm-card__title">Chưa có yêu cầu mua hàng</h2>
            <p className="farm-card__desc">
              Bạn chưa gửi yêu cầu mua nào phù hợp với bộ lọc hiện tại. Hãy chọn một tin nguồn cung đang mở để gửi yêu cầu.
            </p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã yêu cầu</th>
                    <th>Nguồn cung & Hộ nuôi</th>
                    <th>Số lượng</th>
                    <th>Trạng thái</th>
                    <th>Phản hồi từ hộ nuôi</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const badge = B2C_STATUS_META[item.status] || B2C_STATUS_META.new
                    const canCancel = item.status === 'new' || item.status === 'viewed'
                    return (
                      <tr key={item.id}>
                        <td>
                          <p className="farm-table__title">{item.code}</p>
                          <p className="farm-table__sub">{formatB2cDateTime(item.created_at)}</p>
                        </td>
                        <td>
                          <p className="farm-table__title">{item.listing?.title || 'Tin nguồn cung'}</p>
                          <p className="farm-table__sub">{item.seller_farm?.name || 'Hộ nuôi'}</p>
                        </td>
                        <td className="tabular-nums">{formatQuantityKg(item.quantity_kg)}</td>
                        <td>
                          <StatusBadge label={badge.label} tone={badge.tone} icon={badge.icon} />
                        </td>
                        <td>
                          {item.response_note ? (
                            <p className="farm-table__sub">{item.response_note}</p>
                          ) : (
                            <p className="farm-table__sub">Chưa có phản hồi</p>
                          )}
                        </td>
                        <td>
                          {canCancel ? (
                            <button
                              type="button"
                              className="farm-btn farm-btn--sm farm-btn--danger"
                              onClick={() => setCancelTarget(item)}
                            >
                              Hủy yêu cầu
                            </button>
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
                const canCancel = item.status === 'new' || item.status === 'viewed'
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
                      <strong>{item.listing?.title || 'Tin nguồn cung'}</strong> · {item.seller_farm?.name || 'Hộ nuôi'}
                    </p>
                    <p className="farm-card__desc tabular-nums">Số lượng dự kiến: {formatQuantityKg(item.quantity_kg)}</p>
                    {item.response_note ? (
                      <div className="farm-info-box">
                        <p className="farm-table__sub">Phản hồi hộ nuôi: {item.response_note}</p>
                      </div>
                    ) : null}
                    {canCancel ? (
                      <button
                        type="button"
                        className="farm-btn farm-btn--sm farm-btn--danger"
                        onClick={() => setCancelTarget(item)}
                      >
                        Hủy yêu cầu
                      </button>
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

      {cancelTarget ? (
        <div className="farm-modal-backdrop" role="presentation">
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="b2c-cancel-title"
          >
            <div className="farm-modal__header">
              <h2 id="b2c-cancel-title" className="farm-card__title">
                Xác nhận hủy yêu cầu mua hàng
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng"
                disabled={cancelling}
                onClick={() => setCancelTarget(null)}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <div className="farm-modal__body">
              <p className="farm-card__desc">
                Bạn có chắc muốn hủy yêu cầu <strong>{cancelTarget.code}</strong>? Sau khi hủy sẽ không thể khôi phục.
              </p>
              <div className="farm-modal__actions">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  disabled={cancelling}
                  onClick={() => setCancelTarget(null)}
                >
                  Quay lại
                </button>
                <button
                  ref={confirmBtnRef}
                  type="button"
                  className="farm-btn farm-btn--danger"
                  disabled={cancelling}
                  onClick={handleConfirmCancel}
                >
                  {cancelling ? 'Đang hủy...' : 'Xác nhận hủy'}
                </button>
              </div>
            </div>
          </div>
        </div>
      ) : null}
    </CustomerWorkspaceLayout>
  )
}

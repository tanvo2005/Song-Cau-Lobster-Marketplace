import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { RefreshCw } from 'lucide-react'
import { ROLE_CODES } from '../../../constants/auth'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { TraderWorkspaceLayout } from '../../trader'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { formatVnd } from '../../rfq/constants/rfqConstants'
import { fetchOrders } from '../api/orderApi'
import {
  ORDER_STATUS_META,
  PAYMENT_STATUS_META,
  SETTLEMENT_STATUS_META,
} from '../constants/orderConstants'
import '../order.css'
import '../../admin/admin.css'

export function OrderListPage({ roleContext = ROLE_CODES.FARMER }) {
  const [orderStatus, setOrderStatus] = useState('')
  const [paymentStatus, setPaymentStatus] = useState('')
  const [settlementStatus, setSettlementStatus] = useState('')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [isLoading, setIsLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  const isTrader = roleContext === ROLE_CODES.TRADER
  const WorkspaceLayout = isTrader ? TraderWorkspaceLayout : FarmerWorkspaceLayout
  const detailPrefix = isTrader ? '/thuong-lai/don-hang' : '/ho-nuoi/don-hang'

  const loadOrders = useCallback(async () => {
    setIsLoading(true)
    setErrorMessage('')
    try {
      const result = await fetchOrders({
        order_status: orderStatus || undefined,
        payment_status: paymentStatus || undefined,
        settlement_status: settlementStatus || undefined,
        page,
        per_page: 20,
      })
      setItems(result.items)
      setMeta(result.meta)
    } catch (err) {
      setErrorMessage(err?.message || 'Không thể tải danh sách đơn hàng.')
    } finally {
      setIsLoading(false)
    }
  }, [orderStatus, paymentStatus, settlementStatus, page])

  useEffect(() => {
    loadOrders()
  }, [loadOrders])

  const handleClearFilters = () => {
    setOrderStatus('')
    setPaymentStatus('')
    setSettlementStatus('')
    setPage(1)
  }

  return (
    <WorkspaceLayout
      activeNavId="orders"
      pageTitle="Quản lý đơn hàng"
      pageSubtitle="Theo dõi tiến trình giao nhận, đối soát cân thực tế và khai báo thanh toán ngoại tuyến theo 3 nhóm trạng thái độc lập."
      breadcrumbLabel="Đơn hàng"
    >
      <div className="farm-stack">
        <div className="farm-filter-bar" role="region" aria-label="Bộ lọc đơn hàng">
          <div className="farm-field">
            <label htmlFor="filter-order-status" className="farm-field__label">
              Trạng thái đơn
            </label>
            <select
              id="filter-order-status"
              className="farm-select"
              value={orderStatus}
              onChange={(e) => {
                setOrderStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="">Tất cả trạng thái đơn</option>
              {Object.entries(ORDER_STATUS_META).map(([value, m]) => (
                <option key={value} value={value}>
                  {m.label}
                </option>
              ))}
            </select>
          </div>

          <div className="farm-field">
            <label htmlFor="filter-payment-status" className="farm-field__label">
              Trạng thái thanh toán
            </label>
            <select
              id="filter-payment-status"
              className="farm-select"
              value={paymentStatus}
              onChange={(e) => {
                setPaymentStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="">Tất cả thanh toán</option>
              {Object.entries(PAYMENT_STATUS_META).map(([value, m]) => (
                <option key={value} value={value}>
                  {m.label}
                </option>
              ))}
            </select>
          </div>

          <div className="farm-field">
            <label htmlFor="filter-settlement-status" className="farm-field__label">
              Trạng thái đối soát
            </label>
            <select
              id="filter-settlement-status"
              className="farm-select"
              value={settlementStatus}
              onChange={(e) => {
                setSettlementStatus(e.target.value)
                setPage(1)
              }}
            >
              <option value="">Tất cả đối soát</option>
              {Object.entries(SETTLEMENT_STATUS_META).map(([value, m]) => (
                <option key={value} value={value}>
                  {m.label}
                </option>
              ))}
            </select>
          </div>

          <button
            type="button"
            className="farm-btn farm-btn--secondary farm-btn--compact"
            onClick={handleClearFilters}
          >
            Xóa bộ lọc
          </button>
        </div>

        {isLoading ? (
          <div className="farm-card" role="status" aria-live="polite">
            <p className="farm-muted">Đang tải danh sách đơn hàng...</p>
          </div>
        ) : errorMessage ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{errorMessage}</p>
            <div>
              <button type="button" className="farm-btn farm-btn--secondary" onClick={loadOrders}>
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <p className="farm-muted">Chưa có đơn hàng nào khớp bộ lọc hiện tại.</p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã đơn</th>
                    <th>{isTrader ? 'Hộ nuôi' : 'Thương lái'}</th>
                    <th>Sản phẩm</th>
                    <th className="order-num-cell">Khối lượng</th>
                    <th className="order-num-cell">Giá trị</th>
                    <th>3 trạng thái độc lập</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((ord) => {
                    const ordMeta = ORDER_STATUS_META[ord.order_status] || ORDER_STATUS_META.pending_confirmation
                    const payMeta = PAYMENT_STATUS_META[ord.payment_status] || PAYMENT_STATUS_META.unpaid
                    const setMeta = SETTLEMENT_STATUS_META[ord.settlement_status] || SETTLEMENT_STATUS_META.not_started
                    const displayAmount = ord.settlement?.final_amount ?? ord.estimated_total_vnd
                    const displayWeight = ord.settlement?.actual_weight_kg ?? ord.agreed_quantity_kg

                    return (
                      <tr key={ord.id}>
                        <td>
                          <strong>{ord.code}</strong>
                          {ord.rfq_code ? <div className="farm-muted">{ord.rfq_code}</div> : null}
                        </td>
                        <td>
                          <strong>
                            {isTrader
                              ? ord.counterparty?.name || '—'
                              : ord.counterparty?.full_name || '—'}
                          </strong>
                          {!isTrader && ord.counterparty?.business_name ? (
                            <div className="farm-muted">{ord.counterparty.business_name}</div>
                          ) : null}
                        </td>
                        <td>
                          <strong>{ord.species?.name || 'Tôm hùm'}</strong>
                          {ord.size_grade?.name ? <div className="farm-muted">{ord.size_grade.name}</div> : null}
                        </td>
                        <td className="order-num-cell">
                          <strong>{formatQuantityKg(displayWeight)}</strong>
                          <div className="farm-muted">
                            {ord.settlement?.actual_weight_kg ? 'Thực tế' : 'Dự kiến'}
                          </div>
                        </td>
                        <td className="order-num-cell">
                          <span className="admin-price">{formatVnd(displayAmount)}</span>
                          <div className="farm-muted">
                            {ord.settlement?.final_amount !== null && ord.settlement?.final_amount !== undefined
                              ? 'Cuối cùng'
                              : 'Tạm tính'}
                          </div>
                        </td>
                        <td>
                          <div className="order-badges-col">
                            <StatusBadge label={ordMeta.label} tone={ordMeta.tone} icon={ordMeta.icon} />
                            <StatusBadge label={payMeta.label} tone={payMeta.tone} icon={payMeta.icon} />
                            <StatusBadge label={setMeta.label} tone={setMeta.tone} icon={setMeta.icon} />
                          </div>
                        </td>
                        <td>
                          <Link
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            to={`${detailPrefix}/${ord.id}`}
                          >
                            Xem chi tiết
                          </Link>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((ord) => {
                const ordMeta = ORDER_STATUS_META[ord.order_status] || ORDER_STATUS_META.pending_confirmation
                const payMeta = PAYMENT_STATUS_META[ord.payment_status] || PAYMENT_STATUS_META.unpaid
                const setMeta = SETTLEMENT_STATUS_META[ord.settlement_status] || SETTLEMENT_STATUS_META.not_started
                const displayAmount = ord.settlement?.final_amount ?? ord.estimated_total_vnd
                const displayWeight = ord.settlement?.actual_weight_kg ?? ord.agreed_quantity_kg

                return (
                  <article key={ord.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <strong>{ord.code}</strong>
                      <span className="admin-price">{formatVnd(displayAmount)}</span>
                    </div>
                    <p>
                      <strong>{ord.species?.name || 'Tôm hùm'}</strong>
                      {ord.size_grade?.name ? ` · ${ord.size_grade.name}` : ''} · {formatQuantityKg(displayWeight)}
                    </p>
                    <p className="farm-muted">
                      {isTrader ? 'Hộ nuôi' : 'Thương lái'}:{' '}
                      {isTrader ? ord.counterparty?.name || '—' : ord.counterparty?.full_name || '—'}
                    </p>
                    <div className="order-badges-col">
                      <StatusBadge label={ordMeta.label} tone={ordMeta.tone} icon={ordMeta.icon} />
                      <StatusBadge label={payMeta.label} tone={payMeta.tone} icon={payMeta.icon} />
                      <StatusBadge label={setMeta.label} tone={setMeta.tone} icon={setMeta.icon} />
                    </div>
                    <div>
                      <Link
                        className="farm-btn farm-btn--secondary farm-btn--compact"
                        to={`${detailPrefix}/${ord.id}`}
                      >
                        Xem chi tiết
                      </Link>
                    </div>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination" role="navigation" aria-label="Phân trang danh sách đơn hàng">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-muted">
                  Trang {meta.current_page} / {meta.last_page} ({meta.total} đơn)
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </>
        )}
      </div>
    </WorkspaceLayout>
  )
}

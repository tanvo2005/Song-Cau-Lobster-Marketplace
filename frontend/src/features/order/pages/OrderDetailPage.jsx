import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { CheckCircle2, RefreshCw, X } from 'lucide-react'
import { ROLE_CODES } from '../../../constants/auth'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { TraderWorkspaceLayout } from '../../trader'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { formatRfqDateTime, formatVnd } from '../../rfq/constants/rfqConstants'
import {
  cancelOrder,
  completeOrder,
  confirmOrder,
  deliverOrder,
  fetchOrderDetail,
  startOrder,
} from '../api/orderApi'
import { OrderStepper } from '../components/OrderStepper'
import { OrderThreeStatusBar } from '../components/OrderThreeStatusBar'
import '../order.css'
import '../../rfq/rfq.css'
import '../../admin/admin.css'

const TABS = [
  { id: 'overview', label: 'Tổng quan & Tiến trình' },
  { id: 'settlement', label: 'Cân thực tế & Đối soát' },
  { id: 'payment', label: 'Thanh toán ngoại tuyến' },
  { id: 'timeline', label: 'Lịch sử giao dịch' },
]

function resolveNextTransition(order, isTrader) {
  if (!order) {
    return null
  }
  if (order.order_status === 'pending_confirmation' && !isTrader) {
    return { action: 'confirm', label: 'Xác nhận đơn hàng', description: 'Xác nhận sẵn sàng lịch thu hoạch và giao nhận với thương lái.' }
  }
  if (order.order_status === 'confirmed' && !isTrader) {
    return { action: 'start', label: 'Bắt đầu thực hiện', description: 'Chuyển đơn hàng sang giai đoạn đang thu hoạch / chuẩn bị giao.' }
  }
  if (order.order_status === 'in_progress') {
    return { action: 'deliver', label: 'Xác nhận đã giao nhận', description: 'Ghi nhận hàng đã được giao nhận tại điểm hẹn (sau bước này không thể hủy đơn).' }
  }
  if (order.order_status === 'delivered') {
    return {
      action: 'complete',
      label: 'Hoàn tất đơn hàng',
      description: 'Đóng hoàn tất đơn hàng (yêu cầu đối soát cân thực tế đã được cả hai bên xác nhận).',
      disabled: order.settlement_status !== 'confirmed',
    }
  }
  return null
}

export function OrderDetailPage({
  roleContext = ROLE_CODES.FARMER,
  renderSettlementTab = null,
  renderPaymentTab = null,
  renderTimelineTab = null,
}) {
  const { id } = useParams()
  const [order, setOrder] = useState(null)
  const [activeTab, setActiveTab] = useState('overview')
  const [isLoading, setIsLoading] = useState(true)
  const [notFound, setNotFound] = useState(false)
  const [errorMessage, setErrorMessage] = useState('')
  const [feedback, setFeedback] = useState('')
  const [actionError, setActionError] = useState('')

  const [pendingAction, setPendingAction] = useState(null) // { action, label, description } | null
  const [isCancelOpen, setIsCancelOpen] = useState(false)
  const [cancelReason, setCancelReason] = useState('')
  const [cancelError, setCancelError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  const confirmModalRef = useRef(null)
  const confirmCancelBtnRef = useRef(null)
  const cancelModalRef = useRef(null)
  const cancelInputRef = useRef(null)

  const isTrader = roleContext === ROLE_CODES.TRADER
  const WorkspaceLayout = isTrader ? TraderWorkspaceLayout : FarmerWorkspaceLayout
  const listPath = isTrader ? '/thuong-lai/don-hang' : '/ho-nuoi/don-hang'

  const loadOrder = useCallback(async () => {
    setIsLoading(true)
    setNotFound(false)
    setErrorMessage('')
    try {
      const data = await fetchOrderDetail(id)
      if (!data) {
        setNotFound(true)
      } else {
        setOrder(data)
      }
    } catch (err) {
      if (err?.status === 404 || err?.status === 403) {
        setNotFound(true)
      } else {
        setErrorMessage(err?.message || 'Không thể tải thông tin đơn hàng.')
      }
    } finally {
      setIsLoading(false)
    }
  }, [id])

  useEffect(() => {
    setFeedback('')
    setActionError('')
    loadOrder()
  }, [loadOrder])

  const closeModals = () => {
    if (isSubmitting) {
      return
    }
    setPendingAction(null)
    setIsCancelOpen(false)
    setCancelReason('')
    setCancelError('')
  }

  useDialogFocusTrap({
    isOpen: Boolean(pendingAction),
    containerRef: confirmModalRef,
    initialFocusRef: confirmCancelBtnRef,
    onClose: closeModals,
  })

  useDialogFocusTrap({
    isOpen: isCancelOpen,
    containerRef: cancelModalRef,
    initialFocusRef: cancelInputRef,
    onClose: closeModals,
  })

  const executeTransition = async () => {
    if (!order || !pendingAction || isSubmitting) {
      return
    }
    setIsSubmitting(true)
    setActionError('')
    try {
      let response
      if (pendingAction.action === 'confirm') {
        response = await confirmOrder(order.id)
      } else if (pendingAction.action === 'start') {
        response = await startOrder(order.id)
      } else if (pendingAction.action === 'deliver') {
        response = await deliverOrder(order.id)
      } else if (pendingAction.action === 'complete') {
        response = await completeOrder(order.id)
      }
      setPendingAction(null)
      setFeedback(response?.message || 'Đã cập nhật trạng thái đơn hàng.')
      if (response?.data) {
        setOrder(response.data)
      } else {
        loadOrder()
      }
    } catch (err) {
      setPendingAction(null)
      setActionError(err?.message || 'Không thể chuyển trạng thái đơn hàng.')
      if (err?.status === 409) {
        loadOrder()
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleCancelSubmit = async (event) => {
    event.preventDefault()
    if (!order || isSubmitting) {
      return
    }
    const trimmed = cancelReason.trim()
    if (trimmed.length < 5 || trimmed.length > 500) {
      setCancelError('Vui lòng nhập lý do hủy đơn từ 5 đến 500 ký tự.')
      cancelInputRef.current?.focus()
      return
    }

    setIsSubmitting(true)
    setCancelError('')
    try {
      const response = await cancelOrder(order.id, trimmed)
      setIsCancelOpen(false)
      setCancelReason('')
      setFeedback(response?.message || 'Đã hủy đơn hàng và hoàn khối lượng về nguồn cung.')
      if (response?.data) {
        setOrder(response.data)
      } else {
        loadOrder()
      }
    } catch (err) {
      setCancelError(err?.message || 'Không thể hủy đơn hàng lúc này.')
      if (err?.status === 409) {
        setIsCancelOpen(false)
        setActionError(err?.message || 'Trạng thái đơn đã thay đổi.')
        loadOrder()
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const nextTransition = resolveNextTransition(order, isTrader)
  const canCancel =
    order && ['pending_confirmation', 'confirmed', 'in_progress'].includes(order.order_status)

  return (
    <WorkspaceLayout
      activeNavId="orders"
      pageTitle={order ? `Đơn hàng ${order.code}` : 'Chi tiết đơn hàng'}
      pageSubtitle="Theo dõi tiến trình giao nhận, cân thực tế, đối soát hai bên và thanh toán ngoại tuyến."
      breadcrumbLabel={order ? order.code : 'Chi tiết đơn'}
      headerAction={
        <Link className="farm-btn farm-btn--secondary farm-btn--compact" to={listPath}>
          Quay lại danh sách đơn
        </Link>
      }
    >
      {isLoading ? (
        <div className="farm-card" role="status" aria-live="polite">
          <p className="farm-muted">Đang tải chi tiết đơn hàng...</p>
        </div>
      ) : notFound ? (
        <div className="farm-card farm-stack">
          <p className="farm-muted">Không tìm thấy đơn hàng hoặc bạn không có quyền truy cập mục này.</p>
          <div>
            <Link className="farm-btn farm-btn--secondary" to={listPath}>
              Quay về danh sách đơn hàng
            </Link>
          </div>
        </div>
      ) : errorMessage ? (
        <div className="farm-card farm-stack" role="alert">
          <p className="farm-error-text">{errorMessage}</p>
          <div>
            <button type="button" className="farm-btn farm-btn--secondary" onClick={loadOrder}>
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        </div>
      ) : order ? (
        <div className="farm-stack">
          {feedback ? (
            <div className="farm-alert--success" role="status" aria-live="polite">
              <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
              <span>{feedback}</span>
            </div>
          ) : null}

          {actionError ? (
            <div className="farm-alert farm-alert--error" role="alert">
              {actionError}
            </div>
          ) : null}

          <OrderThreeStatusBar
            orderStatus={order.order_status}
            paymentStatus={order.payment_status}
            settlementStatus={order.settlement_status}
          />

          <div className="rfq-tabs-scroll" role="tablist" aria-label="Các mục chi tiết đơn hàng">
            {TABS.map((tab) => {
              const isSelected = activeTab === tab.id
              return (
                <button
                  key={tab.id}
                  type="button"
                  role="tab"
                  aria-selected={isSelected}
                  className={`farm-btn farm-btn--compact ${isSelected ? 'farm-btn--primary' : 'farm-btn--secondary'}`}
                  onClick={() => setActiveTab(tab.id)}
                >
                  {tab.label}
                </button>
              )
            })}
          </div>

          {activeTab === 'overview' ? (
            <div className="farm-stack">
              <OrderStepper orderStatus={order.order_status} />

              {(nextTransition || canCancel) ? (
                <div className="farm-card farm-stack">
                  <div className="farm-actions">
                    {nextTransition ? (
                      <button
                        type="button"
                        className="farm-btn farm-btn--primary"
                        disabled={Boolean(nextTransition.disabled)}
                        onClick={() => setPendingAction(nextTransition)}
                      >
                        {nextTransition.label}
                      </button>
                    ) : null}
                    {canCancel ? (
                      <button
                        type="button"
                        className="farm-btn farm-btn--danger"
                        onClick={() => {
                          setCancelReason('')
                          setCancelError('')
                          setIsCancelOpen(true)
                        }}
                      >
                        Hủy đơn hàng
                      </button>
                    ) : null}
                  </div>
                  {nextTransition?.disabled ? (
                    <p className="farm-muted">
                      Cần cả hai bên xác nhận số liệu cân thực tế ở tab &ldquo;Cân thực tế &amp; Đối soát&rdquo; trước khi hoàn tất đơn hàng.
                    </p>
                  ) : null}
                </div>
              ) : null}

              <section className="farm-card farm-stack" aria-label="Điều kiện đã thỏa thuận">
                <h2 className="farm-card__title">Điều kiện đã thỏa thuận (bản chụp cố định khi tạo đơn)</h2>
                <div className="admin-kv-grid">
                  <div>
                    <span className="farm-muted">Sản phẩm</span>
                    <div>
                      <strong>
                        {order.species?.name || 'Tôm hùm'}
                        {order.size_grade?.name ? ` · ${order.size_grade.name}` : ''}
                      </strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Khu vực</span>
                    <div>
                      <strong>{order.listing?.area?.name || 'Sông Cầu'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">{isTrader ? 'Hộ nuôi' : 'Thương lái'}</span>
                    <div>
                      <strong>
                        {isTrader
                          ? order.counterparty?.name || '—'
                          : order.counterparty?.full_name || '—'}
                      </strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Khối lượng thỏa thuận</span>
                    <div>
                      <strong>{formatQuantityKg(order.agreed_quantity_kg)}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Đơn giá thỏa thuận</span>
                    <div>
                      <span className="admin-price">{formatVnd(order.agreed_unit_price)}/kg</span>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Giá trị tạm tính</span>
                    <div>
                      <strong>{formatVnd(order.estimated_total_vnd)}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Ngày giao dự kiến</span>
                    <div>
                      <strong>{order.expected_delivery_date || '—'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Tạo lúc</span>
                    <div>
                      <strong>{formatRfqDateTime(order.created_at)}</strong>
                    </div>
                  </div>
                </div>

                {order.delivery_terms ? (
                  <p className="farm-muted">
                    <strong>Điều kiện giao nhận:</strong> {order.delivery_terms}
                  </p>
                ) : null}
                {order.payment_terms ? (
                  <p className="farm-muted">
                    <strong>Điều kiện thanh toán ngoại tuyến:</strong> {order.payment_terms}
                  </p>
                ) : null}
                {order.cancel_reason ? (
                  <p className="farm-error-text">Lý do hủy đơn: {order.cancel_reason}</p>
                ) : null}
              </section>
            </div>
          ) : null}

          {activeTab === 'settlement'
            ? renderSettlementTab
              ? renderSettlementTab(order, loadOrder)
              : (
                <div className="farm-card">
                  <p className="farm-muted">
                    Mục Cân thực tế &amp; Đối soát sẽ khả dụng ngay khi hoàn tất kết nối tab đối soát.
                  </p>
                </div>
              )
            : null}

          {activeTab === 'payment'
            ? renderPaymentTab
              ? renderPaymentTab(order, loadOrder)
              : (
                <div className="farm-card">
                  <p className="farm-muted">
                    Mục Thanh toán ngoại tuyến sẽ khả dụng ngay khi hoàn tất kết nối tab thanh toán.
                  </p>
                </div>
              )
            : null}

          {activeTab === 'timeline'
            ? renderTimelineTab
              ? renderTimelineTab(order)
              : (
                <div className="farm-card">
                  <p className="farm-muted">
                    Mục Lịch sử giao dịch sẽ khả dụng ngay khi hoàn tất kết nối tab dòng thời gian.
                  </p>
                </div>
              )
            : null}
        </div>
      ) : null}

      {pendingAction ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModals()
            }
          }}
        >
          <div
            ref={confirmModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="order-transition-modal-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="order-transition-modal-title" className="farm-card__title">
                {pendingAction.label}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp thoại xác nhận"
                onClick={closeModals}
                disabled={isSubmitting}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <p className="farm-muted">{pendingAction.description}</p>
            <div className="farm-modal__actions">
              <button
                ref={confirmCancelBtnRef}
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={closeModals}
                disabled={isSubmitting}
              >
                Hủy
              </button>
              <button
                type="button"
                className="farm-btn farm-btn--primary"
                onClick={executeTransition}
                disabled={isSubmitting}
              >
                {isSubmitting ? 'Đang xử lý...' : 'Xác nhận tiếp tục'}
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {isCancelOpen ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModals()
            }
          }}
        >
          <div
            ref={cancelModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="order-cancel-modal-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="order-cancel-modal-title" className="farm-card__title">
                Hủy đơn hàng {order?.code}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp thoại hủy đơn"
                onClick={closeModals}
                disabled={isSubmitting}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <p className="farm-muted">
              Hủy đơn trước khi giao nhận sẽ hoàn lại khối lượng đã đặt về tin nguồn cung.
              {order?.order_status === 'pending_confirmation'
                ? ' Hủy ở trạng thái Chờ xác nhận không phát sinh phạt.'
                : ''}
            </p>
            <form className="farm-stack" onSubmit={handleCancelSubmit} noValidate>
              <div className="farm-field">
                <label htmlFor="order-cancel-reason" className="farm-field__label">
                  Lý do hủy đơn (5–500 ký tự) *
                </label>
                <textarea
                  ref={cancelInputRef}
                  id="order-cancel-reason"
                  rows={3}
                  className="farm-textarea"
                  value={cancelReason}
                  onChange={(e) => {
                    setCancelReason(e.target.value)
                    setCancelError('')
                  }}
                  aria-invalid={Boolean(cancelError)}
                  disabled={isSubmitting}
                />
                {cancelError ? (
                  <p className="farm-error-text" role="alert">
                    {cancelError}
                  </p>
                ) : null}
              </div>
              <div className="farm-modal__actions">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  onClick={closeModals}
                  disabled={isSubmitting}
                >
                  Quay lại
                </button>
                <button type="submit" className="farm-btn farm-btn--danger" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang hủy...' : 'Xác nhận hủy đơn'}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </WorkspaceLayout>
  )
}

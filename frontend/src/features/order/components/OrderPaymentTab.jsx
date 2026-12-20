import { useCallback, useEffect, useRef, useState } from 'react'
import { CheckCircle2, Info, RefreshCw, X } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatRfqDateTime, formatVnd } from '../../rfq/constants/rfqConstants'
import {
  confirmOrderPayment,
  declareOrderPayment,
  disputeOrderPayment,
  fetchOrderPayments,
} from '../api/orderApi'
import {
  OFFLINE_PAYMENT_METHODS,
  OFFLINE_PAYMENT_METHOD_LABELS,
  OFFLINE_PAYMENT_NOTICE,
  ORDER_PAYMENT_ITEM_STATUS_META,
  PAYMENT_STATUS_META,
} from '../constants/orderConstants'

export function OrderPaymentTab({ order, onOrderChanged }) {
  const [items, setItems] = useState([])
  const [summary, setSummary] = useState(null)
  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')

  const [method, setMethod] = useState('cash')
  const [amount, setAmount] = useState('')
  const [paidAt, setPaidAt] = useState('')
  const [note, setNote] = useState('')
  const [formErrors, setFormErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [feedback, setFeedback] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  const [confirmTarget, setConfirmTarget] = useState(null)
  const [disputeTarget, setDisputeTarget] = useState(null)
  const [disputeNote, setDisputeNote] = useState('')
  const [disputeError, setDisputeError] = useState('')

  const amountRef = useRef(null)
  const confirmModalRef = useRef(null)
  const confirmCancelRef = useRef(null)
  const disputeModalRef = useRef(null)
  const disputeInputRef = useRef(null)

  const loadPayments = useCallback(async () => {
    if (!order?.id) {
      return
    }
    setIsLoading(true)
    setLoadError('')
    try {
      const result = await fetchOrderPayments(order.id)
      setItems(result.items)
      setSummary(result.summary)
    } catch (err) {
      setLoadError(err?.message || 'Không thể tải thông tin thanh toán ngoại tuyến.')
    } finally {
      setIsLoading(false)
    }
  }, [order?.id])

  useEffect(() => {
    loadPayments()
  }, [loadPayments])

  const closeModals = () => {
    if (isSubmitting) {
      return
    }
    setConfirmTarget(null)
    setDisputeTarget(null)
    setDisputeNote('')
    setDisputeError('')
  }

  useDialogFocusTrap({
    isOpen: Boolean(confirmTarget),
    containerRef: confirmModalRef,
    initialFocusRef: confirmCancelRef,
    onClose: closeModals,
  })

  useDialogFocusTrap({
    isOpen: Boolean(disputeTarget),
    containerRef: disputeModalRef,
    initialFocusRef: disputeInputRef,
    onClose: closeModals,
  })

  if (isLoading) {
    return (
      <div className="farm-card" role="status" aria-live="polite">
        <p className="farm-muted">Đang tải danh sách thanh toán ngoại tuyến...</p>
      </div>
    )
  }

  if (loadError) {
    return (
      <div className="farm-card farm-stack" role="alert">
        <p className="farm-error-text">{loadError}</p>
        <div>
          <button type="button" className="farm-btn farm-btn--secondary" onClick={loadPayments}>
            <RefreshCw size={16} aria-hidden="true" focusable="false" />
            <span>Thử lại</span>
          </button>
        </div>
      </div>
    )
  }

  const isCancelled = order.order_status === 'cancelled'
  const payStatusMeta =
    PAYMENT_STATUS_META[summary?.payment_status || order.payment_status] || PAYMENT_STATUS_META.unpaid

  const handleDeclare = async (event) => {
    event.preventDefault()
    if (isSubmitting || isCancelled) {
      return
    }

    const amtTrim = amount.trim()
    if (!amtTrim || !/^\d+$/.test(amtTrim) || Number(amtTrim) <= 0) {
      setFormErrors({ amount: 'Số tiền phải là số nguyên dương (VNĐ).' })
      amountRef.current?.focus()
      return
    }

    setIsSubmitting(true)
    setFormErrors({})
    setSubmitError('')
    setFeedback('')

    try {
      const response = await declareOrderPayment(order.id, {
        method,
        amount: Number(amtTrim),
        paid_at: paidAt.trim() || null,
        note: note.trim() || null,
      })
      setAmount('')
      setPaidAt('')
      setNote('')
      setFeedback(response?.message || 'Đã khai báo thanh toán ngoại tuyến.')
      await loadPayments()
      onOrderChanged?.()
    } catch (err) {
      setSubmitError(err?.message || 'Không thể khai báo thanh toán lúc này.')
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleConfirmPayment = async () => {
    if (!confirmTarget || isSubmitting) {
      return
    }
    setIsSubmitting(true)
    setSubmitError('')
    try {
      const response = await confirmOrderPayment(order.id, confirmTarget.id)
      setConfirmTarget(null)
      setFeedback(response?.message || 'Đã xác nhận nhận thanh toán ngoại tuyến.')
      await loadPayments()
      onOrderChanged?.()
    } catch (err) {
      setConfirmTarget(null)
      setSubmitError(err?.message || 'Không thể xác nhận khoản thanh toán.')
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleDisputePayment = async (event) => {
    event.preventDefault()
    if (!disputeTarget || isSubmitting) {
      return
    }
    const trimmed = disputeNote.trim()
    if (trimmed.length < 5 || trimmed.length > 500) {
      setDisputeError('Vui lòng nhập lý do tranh chấp từ 5 đến 500 ký tự.')
      disputeInputRef.current?.focus()
      return
    }
    setIsSubmitting(true)
    setDisputeError('')
    try {
      const response = await disputeOrderPayment(order.id, disputeTarget.id, trimmed)
      setDisputeTarget(null)
      setDisputeNote('')
      setFeedback(response?.message || 'Đã báo tranh chấp khoản thanh toán ngoại tuyến.')
      await loadPayments()
      onOrderChanged?.()
    } catch (err) {
      setDisputeError(err?.message || 'Không thể gửi báo tranh chấp.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="farm-stack">
      <div className="order-offline-notice" role="note">
        <Info size={18} aria-hidden="true" focusable="false" />
        <span>{OFFLINE_PAYMENT_NOTICE}</span>
      </div>

      {feedback ? (
        <div className="farm-alert--success" role="status" aria-live="polite">
          <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
          <span>{feedback}</span>
        </div>
      ) : null}

      {submitError ? (
        <div className="farm-alert farm-alert--error" role="alert">
          {submitError}
        </div>
      ) : null}

      <section className="order-compare-box" aria-label="Tóm tắt đối chiếu thanh toán">
        <div className="admin-kv-grid">
          <div>
            <span className="farm-muted">Tổng giá trị đơn</span>
            <div>
              <strong>{formatVnd(summary?.target_total_vnd ?? order.estimated_total_vnd)}</strong>
            </div>
          </div>
          <div>
            <span className="farm-muted">Đã xác nhận thanh toán</span>
            <div>
              <strong>{formatVnd(summary?.confirmed_total_vnd ?? 0)}</strong>
            </div>
          </div>
          <div>
            <span className="farm-muted">Còn lại</span>
            <div>
              <span className="admin-price">{formatVnd(summary?.remaining_vnd ?? order.estimated_total_vnd)}</span>
            </div>
          </div>
          <div>
            <span className="farm-muted">Trạng thái thanh toán</span>
            <div>
              <StatusBadge label={payStatusMeta.label} tone={payStatusMeta.tone} icon={payStatusMeta.icon} />
            </div>
          </div>
        </div>
      </section>

      {!isCancelled ? (
        <section className="farm-card farm-stack" aria-label="Biểu mẫu khai báo thanh toán ngoại tuyến">
          <h2 className="farm-card__title">Khai báo khoản thanh toán ngoại tuyến</h2>
          <form className="farm-stack" onSubmit={handleDeclare} noValidate>
            <div className="admin-kv-grid">
              <div className="farm-field">
                <label htmlFor="pay-method" className="farm-field__label">
                  Phương thức thanh toán *
                </label>
                <select
                  id="pay-method"
                  className="farm-select"
                  value={method}
                  onChange={(e) => setMethod(e.target.value)}
                  disabled={isSubmitting}
                >
                  {OFFLINE_PAYMENT_METHODS.map((opt) => (
                    <option key={opt.value} value={opt.value}>
                      {opt.label}
                    </option>
                  ))}
                </select>
              </div>

              <div className="farm-field">
                <label htmlFor="pay-amount" className="farm-field__label">
                  Số tiền (VNĐ) *
                </label>
                <input
                  ref={amountRef}
                  id="pay-amount"
                  type="text"
                  inputMode="numeric"
                  className="farm-input"
                  placeholder="Ví dụ: 30000000"
                  value={amount}
                  onChange={(e) => {
                    setAmount(e.target.value)
                    setFormErrors({})
                  }}
                  aria-invalid={Boolean(formErrors.amount)}
                  disabled={isSubmitting}
                />
                {formErrors.amount ? (
                  <p className="farm-error-text" role="alert">
                    {formErrors.amount}
                  </p>
                ) : null}
              </div>

              <div className="farm-field">
                <label htmlFor="pay-date" className="farm-field__label">
                  Thời điểm thanh toán (tùy chọn)
                </label>
                <input
                  id="pay-date"
                  type="datetime-local"
                  className="farm-input"
                  value={paidAt}
                  onChange={(e) => setPaidAt(e.target.value)}
                  disabled={isSubmitting}
                />
              </div>
            </div>

            <div className="farm-field">
              <label htmlFor="pay-note" className="farm-field__label">
                Ghi chú đối chiếu (tùy chọn)
              </label>
              <textarea
                id="pay-note"
                rows={2}
                maxLength={500}
                className="farm-textarea"
                placeholder="Ghi nhận đợt thanh toán, biên nhận... Không nhập số thẻ ngân hàng hoặc mật khẩu."
                value={note}
                onChange={(e) => setNote(e.target.value)}
                disabled={isSubmitting}
              />
            </div>

            <div>
              <button type="submit" className="farm-btn farm-btn--primary" disabled={isSubmitting}>
                {isSubmitting ? 'Đang khai báo...' : 'Khai báo thanh toán'}
              </button>
            </div>
          </form>
        </section>
      ) : null}

      <section className="farm-card farm-stack" aria-label="Danh sách các lần khai báo thanh toán">
        <h3 className="farm-card__title">Lịch sử khai báo thanh toán ngoại tuyến</h3>
        {items.length === 0 ? (
          <p className="farm-muted">Chưa có khoản thanh toán nào được khai báo cho đơn hàng này.</p>
        ) : (
          <ul className="admin-timeline">
            {items.map((p) => {
              const pMeta = ORDER_PAYMENT_ITEM_STATUS_META[p.status] || ORDER_PAYMENT_ITEM_STATUS_META.declared
              return (
                <li key={p.id} className="admin-timeline__item">
                  <div className="farm-card__header">
                    <div>
                      <span className="admin-price">{formatVnd(p.amount)}</span> ·{' '}
                      <strong>{OFFLINE_PAYMENT_METHOD_LABELS[p.method] || p.method}</strong>
                    </div>
                    <StatusBadge label={pMeta.label} tone={pMeta.tone} icon={pMeta.icon} />
                  </div>
                  <p className="farm-muted">
                    Người khai báo: {p.declared_by?.full_name || '—'} · Thời điểm: {formatRfqDateTime(p.paid_at || p.created_at)}
                  </p>
                  {p.confirmed_by ? (
                    <p className="farm-muted">
                      Phản hồi bởi: {p.confirmed_by.full_name} ({formatRfqDateTime(p.confirmed_at)})
                    </p>
                  ) : null}
                  {p.note ? <p className="farm-muted">Ghi chú: {p.note}</p> : null}
                  {p.can_current_user_respond ? (
                    <div className="farm-actions">
                      <button
                        type="button"
                        className="farm-btn farm-btn--primary farm-btn--compact"
                        onClick={() => setConfirmTarget(p)}
                      >
                        Xác nhận đã nhận
                      </button>
                      <button
                        type="button"
                        className="farm-btn farm-btn--danger farm-btn--compact"
                        onClick={() => {
                          setDisputeNote('')
                          setDisputeError('')
                          setDisputeTarget(p)
                        }}
                      >
                        Báo tranh chấp
                      </button>
                    </div>
                  ) : null}
                </li>
              )
            })}
          </ul>
        )}
      </section>

      {confirmTarget ? (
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
            aria-labelledby="confirm-pay-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="confirm-pay-title" className="farm-card__title">
                Xác nhận đã nhận thanh toán
              </h2>
              <button type="button" className="farm-icon-btn" aria-label="Đóng" onClick={closeModals}>
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <p className="farm-muted">
              Xác nhận bạn đã thực nhận khoản thanh toán ngoại tuyến{' '}
              <strong className="admin-price">{formatVnd(confirmTarget.amount)}</strong> ({OFFLINE_PAYMENT_METHOD_LABELS[confirmTarget.method] || confirmTarget.method}).
            </p>
            <div className="farm-modal__actions">
              <button ref={confirmCancelRef} type="button" className="farm-btn farm-btn--secondary" onClick={closeModals}>
                Quay lại
              </button>
              <button type="button" className="farm-btn farm-btn--primary" onClick={handleConfirmPayment} disabled={isSubmitting}>
                {isSubmitting ? 'Đang xác nhận...' : 'Xác nhận nhận tiền'}
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {disputeTarget ? (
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
            ref={disputeModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="dispute-pay-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="dispute-pay-title" className="farm-card__title">
                Báo tranh chấp khoản thanh toán
              </h2>
              <button type="button" className="farm-icon-btn" aria-label="Đóng" onClick={closeModals}>
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <form className="farm-stack" onSubmit={handleDisputePayment} noValidate>
              <div className="farm-field">
                <label htmlFor="dispute-pay-note" className="farm-field__label">
                  Lý do tranh chấp (5–500 ký tự) *
                </label>
                <textarea
                  ref={disputeInputRef}
                  id="dispute-pay-note"
                  rows={3}
                  className="farm-textarea"
                  value={disputeNote}
                  onChange={(e) => {
                    setDisputeNote(e.target.value)
                    setDisputeError('')
                  }}
                  aria-invalid={Boolean(disputeError)}
                />
                {disputeError ? (
                  <p className="farm-error-text" role="alert">
                    {disputeError}
                  </p>
                ) : null}
              </div>
              <div className="farm-modal__actions">
                <button type="button" className="farm-btn farm-btn--secondary" onClick={closeModals}>
                  Hủy
                </button>
                <button type="submit" className="farm-btn farm-btn--danger" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang gửi...' : 'Gửi báo tranh chấp'}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  )
}

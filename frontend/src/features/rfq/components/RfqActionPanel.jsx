import { useEffect, useRef, useState } from 'react'
import { AlertTriangle, X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { confirmQuotation, rejectQuotation } from '../api/rfqApi'
import {
  RFQ_LIMITS,
  RFQ_STATUS_META,
  calculateEstimatedVnd,
  formatVnd,
} from '../constants/rfqConstants'
import { QuotationFormModal } from './QuotationFormModal'

const ACTIVE_STATUSES = new Set(['sent', 'quoted', 'responding'])

/**
 * Khối hành động theo lượt (S4-09):
 * - Chỉ 1 CTA chính (brand-coral + coral-label) cho người đang đến lượt.
 * - Tuyệt đối không hiển thị nút tự chấp nhận cho bên vừa gửi đề xuất mới nhất (Q2).
 */
export function RfqActionPanel({ rfq, onUpdated, onConflict }) {
  const [modalMode, setModalMode] = useState(null) // 'initial' | 'counter' | 'confirm' | 'reject' | null
  const [rejectReason, setRejectReason] = useState('')
  const [rejectError, setRejectError] = useState('')
  const [actionError, setActionError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)

  const confirmModalRef = useRef(null)
  const confirmCancelRef = useRef(null)
  const rejectModalRef = useRef(null)
  const rejectInputRef = useRef(null)

  const closeModal = () => {
    if (isSubmitting) {
      return
    }
    setModalMode(null)
    setRejectReason('')
    setRejectError('')
    setActionError('')
  }

  useDialogFocusTrap({
    isOpen: modalMode === 'confirm',
    containerRef: confirmModalRef,
    initialFocusRef: confirmCancelRef,
    onClose: closeModal,
  })

  useDialogFocusTrap({
    isOpen: modalMode === 'reject',
    containerRef: rejectModalRef,
    initialFocusRef: rejectInputRef,
    onClose: closeModal,
  })

  useEffect(() => {
    setActionError('')
  }, [rfq?.id, rfq?.status, rfq?.quotations?.length])

  if (!rfq) {
    return null
  }

  const isTerminal = !ACTIVE_STATUSES.has(rfq.status) || Boolean(rfq.is_expired)
  const displayKey = rfq.display_status || rfq.status
  const statusMeta = RFQ_STATUS_META[displayKey] || RFQ_STATUS_META.sent
  const quotations = Array.isArray(rfq.quotations) ? rfq.quotations : []
  const latestSent = [...quotations].reverse().find((q) => q.status === 'sent') || null

  if (isTerminal) {
    return (
      <div className="farm-card farm-stack">
        <p className="farm-muted">
          Yêu cầu báo giá đã kết thúc với trạng thái <strong>{statusMeta.label}</strong>. Các thao tác phản hồi đã được khóa.
        </p>
        {rfq.close_reason ? (
          <p className="farm-muted">
            <strong>Lý do đóng:</strong> {rfq.close_reason}
          </p>
        ) : null}
      </div>
    )
  }

  // Case 1: RFQ is at 'sent' (no quotation yet)
  if (rfq.status === 'sent') {
    if (rfq.viewer_side === 'seller') {
      return (
        <div className="farm-card farm-stack">
          <p className="farm-muted">
            Đến lượt bạn phản hồi yêu cầu báo giá của thương lái bằng cách gửi báo giá đầu tiên (V1).
          </p>
          <div>
            <button
              type="button"
              className="farm-btn farm-btn--primary"
              onClick={() => setModalMode('initial')}
            >
              Gửi báo giá
            </button>
          </div>

          <QuotationFormModal
            isOpen={modalMode === 'initial'}
            mode="initial"
            rfq={rfq}
            onClose={closeModal}
            onSuccess={() => {
              setModalMode(null)
              onUpdated?.('Đã gửi báo giá đầu tiên (V1) thành công.')
            }}
          />
        </div>
      )
    }

    return (
      <div className="farm-card">
        <p className="admin-readonly-banner">
          Đã gửi yêu cầu báo giá — đang chờ hộ nuôi gửi báo giá đầu tiên.
        </p>
      </div>
    )
  }

  // Case 2: Active negotiation with a latest 'sent' quotation
  if (!latestSent) {
    return null
  }

  const isMyTurn = latestSent.proposer_side !== rfq.viewer_side

  if (!isMyTurn) {
    return (
      <div className="farm-card">
        <p className="admin-readonly-banner">
          Đã gửi đề xuất phiên bản V{latestSent.version_no} — đang chờ đối tác phản hồi.
        </p>
      </div>
    )
  }

  const estimated = calculateEstimatedVnd(latestSent.quantity_kg, latestSent.unit_price)

  const handleConfirmAgreement = async () => {
    if (isSubmitting) {
      return
    }
    setIsSubmitting(true)
    setActionError('')
    try {
      const response = await confirmQuotation(latestSent.id)
      setModalMode(null)
      onUpdated?.(response?.message || 'Đã chốt thỏa thuận thành công.', response?.data || null)
    } catch (err) {
      if (err?.status === 409) {
        setModalMode(null)
        onConflict?.(err?.message || 'Đề xuất đã thay đổi do thao tác đồng thời. Hệ thống đã tải lại trạng thái mới nhất.')
      } else {
        setActionError(err?.message || 'Không thể chấp nhận thỏa thuận lúc này.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleRejectQuotation = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }
    const trimmed = rejectReason.trim()
    if (trimmed.length < RFQ_LIMITS.REASON_MIN || trimmed.length > RFQ_LIMITS.REASON_MAX) {
      setRejectError(`Vui lòng nhập lý do từ chối từ ${RFQ_LIMITS.REASON_MIN} đến ${RFQ_LIMITS.REASON_MAX} ký tự.`)
      rejectInputRef.current?.focus()
      return
    }

    setIsSubmitting(true)
    setRejectError('')
    try {
      const response = await rejectQuotation(latestSent.id, trimmed)
      setModalMode(null)
      setRejectReason('')
      onUpdated?.(response?.message || 'Đã từ chối đề xuất và kết thúc yêu cầu báo giá.', response?.data || null)
    } catch (err) {
      if (err?.status === 409) {
        setModalMode(null)
        onConflict?.(err?.message || 'Đề xuất đã thay đổi. Hệ thống đã tải lại trạng thái mới nhất.')
      } else {
        setRejectError(err?.message || 'Không thể từ chối đề xuất lúc này.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="farm-card farm-stack">
      <div>
        <h2 className="farm-card__title">Đến lượt bạn phản hồi đề xuất V{latestSent.version_no}</h2>
        <p className="farm-muted">
          Chấp nhận thỏa thuận nếu điều kiện đã phù hợp, gửi đề xuất điều chỉnh mới hoặc từ chối để kết thúc thương lượng.
        </p>
      </div>

      <div className="farm-actions">
        <button
          type="button"
          className="farm-btn farm-btn--primary"
          onClick={() => {
            setActionError('')
            setModalMode('confirm')
          }}
        >
          Chấp nhận thỏa thuận
        </button>
        <button
          type="button"
          className="farm-btn farm-btn--secondary"
          onClick={() => setModalMode('counter')}
        >
          Đề xuất điều chỉnh
        </button>
        <button
          type="button"
          className="farm-btn farm-btn--danger"
          onClick={() => {
            setRejectReason('')
            setRejectError('')
            setModalMode('reject')
          }}
        >
          Từ chối đề xuất
        </button>
      </div>

      <QuotationFormModal
        isOpen={modalMode === 'counter'}
        mode="counter"
        rfq={rfq}
        targetQuotation={latestSent}
        onClose={closeModal}
        onSuccess={() => {
          setModalMode(null)
          onUpdated?.(`Đã gửi đề xuất điều chỉnh phiên bản V${latestSent.version_no + 1} thành công.`)
        }}
      />

      {modalMode === 'confirm' ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModal()
            }
          }}
        >
          <div
            ref={confirmModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="confirm-agreement-modal-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="confirm-agreement-modal-title" className="farm-card__title">
                Xác nhận chốt thỏa thuận (V{latestSent.version_no})
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp thoại xác nhận thỏa thuận"
                onClick={closeModal}
                disabled={isSubmitting}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            <div className="rfq-warning-box" role="note">
              <AlertTriangle size={18} aria-hidden="true" focusable="false" />
              <span>
                <strong>Cam kết chính thức không thể hoàn tác:</strong> Sau khi chấp nhận, phiên bản V{latestSent.version_no} sẽ trở thành thỏa thuận chính thức giữa hai bên.
              </span>
            </div>

            <div className="rfq-summary-box">
              <p>
                <strong>Đơn giá:</strong> <span className="rfq-price">{formatVnd(latestSent.unit_price)}/kg</span>
              </p>
              <p>
                <strong>Số lượng:</strong> {formatQuantityKg(latestSent.quantity_kg)}
              </p>
              <p>
                <strong>Giá trị tạm tính:</strong> <strong>{estimated ? formatVnd(estimated) : '—'}</strong>
              </p>
              {latestSent.delivery_terms ? (
                <p className="farm-muted">
                  <strong>Giao nhận:</strong> {latestSent.delivery_terms}
                </p>
              ) : null}
              {latestSent.payment_terms ? (
                <p className="farm-muted">
                  <strong>Thanh toán ngoại tuyến:</strong> {latestSent.payment_terms}
                </p>
              ) : null}
              {latestSent.delivery_date ? (
                <p className="farm-muted">
                  <strong>Ngày giao dự kiến:</strong> {latestSent.delivery_date}
                </p>
              ) : null}
            </div>

            {actionError ? (
              <div className="farm-alert farm-alert--error" role="alert">
                {actionError}
              </div>
            ) : null}

            <div className="farm-modal__actions">
              <button
                ref={confirmCancelRef}
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={closeModal}
                disabled={isSubmitting}
              >
                Quay lại
              </button>
              <button
                type="button"
                className="farm-btn farm-btn--primary"
                onClick={handleConfirmAgreement}
                disabled={isSubmitting}
              >
                {isSubmitting ? 'Đang xác nhận...' : 'Xác nhận chốt thỏa thuận'}
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {modalMode === 'reject' ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModal()
            }
          }}
        >
          <div
            ref={rejectModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="reject-quote-modal-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="reject-quote-modal-title" className="farm-card__title">
                Từ chối đề xuất V{latestSent.version_no}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp thoại từ chối"
                onClick={closeModal}
                disabled={isSubmitting}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            <form className="farm-stack" onSubmit={handleRejectQuotation} noValidate>
              <div className="farm-field">
                <label htmlFor="reject-quote-reason" className="farm-field__label">
                  Lý do từ chối ({RFQ_LIMITS.REASON_MIN}–{RFQ_LIMITS.REASON_MAX} ký tự) *
                </label>
                <textarea
                  ref={rejectInputRef}
                  id="reject-quote-reason"
                  rows={3}
                  className="farm-textarea"
                  value={rejectReason}
                  onChange={(e) => {
                    setRejectReason(e.target.value)
                    setRejectError('')
                  }}
                  aria-invalid={Boolean(rejectError)}
                  disabled={isSubmitting}
                />
                {rejectError ? (
                  <p className="farm-error-text" role="alert">
                    {rejectError}
                  </p>
                ) : null}
              </div>

              <div className="farm-modal__actions">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  onClick={closeModal}
                  disabled={isSubmitting}
                >
                  Hủy
                </button>
                <button type="submit" className="farm-btn farm-btn--danger" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang gửi...' : 'Xác nhận từ chối'}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  )
}

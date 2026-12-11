import { useRef } from 'react'
import { AlertCircle, AlertTriangle, X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'

/**
 * Modal xác nhận dùng chung cho các hành động chuyển trạng thái / xóa bản nháp / xóa ảnh.
 * @param {{ isOpen: boolean, title: string, description: string, warningText?: string, confirmLabel: string, confirmVariant?: 'primary' | 'navy', isSubmitting?: boolean, errorMessage?: string, onClose: () => void, onConfirm: () => Promise<void> | void }} props
 */
export function SupplyActionConfirmModal({
  isOpen,
  title,
  description,
  warningText = '',
  confirmLabel,
  confirmVariant = 'navy',
  isSubmitting = false,
  errorMessage = '',
  onClose,
  onConfirm,
}) {
  const modalRef = useRef(null)
  const cancelRef = useRef(null)

  useDialogFocusTrap({
    isOpen,
    containerRef: modalRef,
    initialFocusRef: cancelRef,
    canClose: !isSubmitting,
    onClose,
  })

  if (!isOpen) {
    return null
  }

  return (
    <div
      className="farm-modal-backdrop"
      role="presentation"
      onClick={(event) => {
        if (event.target === event.currentTarget && !isSubmitting) {
          onClose()
        }
      }}
    >
      <div
        ref={modalRef}
        className="farm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="supply-confirm-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="supply-confirm-modal-title" className="farm-card__heading">
            {title}
          </h2>
          <button
            type="button"
            className="farm-icon-btn"
            aria-label="Đóng hộp thoại"
            disabled={isSubmitting}
            onClick={onClose}
          >
            <X size={20} aria-hidden="true" focusable="false" />
          </button>
        </div>

        <p className="farm-copy">{description}</p>

        {warningText ? (
          <div className="farm-notice farm-notice--warning">
            <AlertTriangle
              className="farm-notice__icon"
              size={18}
              aria-hidden="true"
              focusable="false"
            />
            <span>{warningText}</span>
          </div>
        ) : null}

        {errorMessage ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <AlertCircle
              className="farm-notice__icon"
              size={18}
              aria-hidden="true"
              focusable="false"
            />
            <span>{errorMessage}</span>
          </div>
        ) : null}

        <div className="farm-actions">
          <button
            ref={cancelRef}
            type="button"
            className="farm-btn farm-btn--secondary"
            disabled={isSubmitting}
            onClick={onClose}
          >
            Hủy
          </button>
          <button
            type="button"
            className={
              confirmVariant === 'primary'
                ? 'farm-btn farm-btn--primary'
                : 'farm-btn farm-btn--navy'
            }
            disabled={isSubmitting}
            onClick={onConfirm}
          >
            {isSubmitting ? 'Đang xử lý...' : confirmLabel}
          </button>
        </div>
      </div>
    </div>
  )
}

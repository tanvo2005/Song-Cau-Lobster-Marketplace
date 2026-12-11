import { useRef } from 'react'
import { AlertTriangle, X } from 'lucide-react'
import { useDialogFocusTrap } from '../hooks/useDialogFocusTrap'

/**
 * Modal xác nhận Ngừng sử dụng (kèm cảnh báo ADR-0004) hoặc Kích hoạt lại bè nuôi.
 * @param {{ raft: Record<string, unknown> | null, isSubmitting: boolean, errorMessage?: string, onClose: () => void, onConfirm: () => Promise<void> }} props
 */
export function RaftToggleStatusModal({
  raft,
  isSubmitting,
  errorMessage = '',
  onClose,
  onConfirm,
}) {
  const modalRef = useRef(null)
  const cancelBtnRef = useRef(null)

  useDialogFocusTrap({
    isOpen: Boolean(raft),
    containerRef: modalRef,
    initialFocusRef: cancelBtnRef,
    canClose: !isSubmitting,
    onClose,
  })

  if (!raft) {
    return null
  }

  const isDeactivating = raft.status === 'active'
  const raftCode = String(raft.code || '')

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
        aria-labelledby="raft-toggle-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="raft-toggle-modal-title" className="farm-card__heading">
            {isDeactivating ? `Ngừng sử dụng bè ${raftCode}?` : `Kích hoạt lại bè ${raftCode}?`}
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

        {isDeactivating ? (
          <div className="farm-notice farm-notice--warning">
            <AlertTriangle
              className="farm-notice__icon"
              size={20}
              aria-hidden="true"
              focusable="false"
            />
            <div className="farm-stack">
              <p className="m-0">
                Các tin đăng đang mở gắn với bè này sẽ tự động chuyển về trạng thái{' '}
                <strong>Chờ duyệt</strong> để quản trị viên kiểm tra lại.
              </p>
              <p className="m-0">
                Bè ở trạng thái Ngừng sử dụng sẽ không thể chọn khi tạo hoặc cập nhật tin đăng mới.
                Các tin đã kết thúc giữ nguyên.
              </p>
            </div>
          </div>
        ) : (
          <p className="farm-copy">
            Sau khi kích hoạt lại, bạn có thể tiếp tục chọn bè này cho các tin đăng nguồn cung mới.
          </p>
        )}

        {errorMessage ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <span>{errorMessage}</span>
          </div>
        ) : null}

        <div className="farm-actions">
          <button
            ref={cancelBtnRef}
            type="button"
            className="farm-btn farm-btn--secondary"
            disabled={isSubmitting}
            onClick={onClose}
          >
            Hủy
          </button>
          <button
            type="button"
            className={isDeactivating ? 'farm-btn farm-btn--navy' : 'farm-btn farm-btn--primary'}
            disabled={isSubmitting}
            onClick={onConfirm}
          >
            {isSubmitting
              ? 'Đang xử lý...'
              : isDeactivating
                ? 'Xác nhận ngừng sử dụng'
                : 'Xác nhận kích hoạt'}
          </button>
        </div>
      </div>
    </div>
  )
}

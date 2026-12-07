import { AlertCircle } from 'lucide-react'
import { AUTH_MESSAGES } from '../../constants/auth'

/**
 * Hiển thị trạng thái lỗi dùng chung (bao gồm lỗi 403 hoặc lỗi kết nối) với nút thử lại tùy chọn.
 * @param {{ title?: string, message?: string, onRetry?: () => void, retryLabel?: string }} props
 */
export function ErrorState({
  title = 'Đã có sự cố xảy ra',
  message = AUTH_MESSAGES.unknownError,
  onRetry,
  retryLabel = 'Thử lại',
}) {
  return (
    <div className="feedback-state feedback-state--error" role="alert">
      <AlertCircle className="feedback-state__icon" aria-hidden="true" focusable="false" />
      <div className="feedback-state__content">
        <h2 className="feedback-state__title">{title}</h2>
        <p className="feedback-state__message">{message}</p>
        {onRetry ? (
          <button className="button button--small button--outline" type="button" onClick={onRetry}>
            {retryLabel}
          </button>
        ) : null}
      </div>
    </div>
  )
}

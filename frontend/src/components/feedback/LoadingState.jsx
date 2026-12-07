import { LoaderCircle } from 'lucide-react'
import { AUTH_MESSAGES } from '../../constants/auth'

/**
 * Hiển thị trạng thái đang tải dữ liệu dùng chung, hỗ trợ trình đọc màn hình.
 * @param {{ message?: string }} props
 */
export function LoadingState({ message = AUTH_MESSAGES.loading }) {
  return (
    <div className="feedback-state feedback-state--loading" role="status" aria-live="polite">
      <LoaderCircle className="feedback-state__spinner" aria-hidden="true" focusable="false" />
      <p className="feedback-state__message">{message}</p>
    </div>
  )
}

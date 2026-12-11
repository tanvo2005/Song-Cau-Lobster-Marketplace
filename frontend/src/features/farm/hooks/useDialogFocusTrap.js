import { useEffect, useRef } from 'react'

const FOCUSABLE_SELECTOR = [
  'a[href]',
  'button:not([disabled])',
  'input:not([disabled]):not([type="hidden"])',
  'select:not([disabled])',
  'textarea:not([disabled])',
  '[tabindex]:not([tabindex="-1"])',
].join(', ')

/**
 * Lấy danh sách phần tử có thể nhận focus trong hộp thoại.
 * @param {HTMLElement | null} container
 * @returns {HTMLElement[]}
 */
function getFocusableElements(container) {
  if (!container) {
    return []
  }

  return Array.from(container.querySelectorAll(FOCUSABLE_SELECTOR)).filter((el) => {
    if (!(el instanceof HTMLElement)) {
      return false
    }
    return !el.hasAttribute('disabled') && el.getAttribute('aria-hidden') !== 'true'
  })
}

/**
 * Hook quản lý focus cho Modal / Drawer theo WCAG & UI/UX Pro Max:
 * - Chuyển focus vào bên trong khi mở
 * - Giữ focus (focus trap) khi nhấn Tab / Shift+Tab
 * - Đóng bằng Escape (nếu cho phép)
 * - Khóa cuộn body khi mở và khôi phục focus về phần tử kích hoạt khi đóng
 * @param {{ isOpen: boolean, containerRef: import('react').RefObject<HTMLElement | null>, initialFocusRef?: import('react').RefObject<HTMLElement | null>, canClose?: boolean, onClose: () => void }} options
 */
export function useDialogFocusTrap({
  isOpen,
  containerRef,
  initialFocusRef,
  canClose = true,
  onClose,
}) {
  const onCloseRef = useRef(onClose)
  const canCloseRef = useRef(canClose)

  useEffect(() => {
    onCloseRef.current = onClose
    canCloseRef.current = canClose
  }, [onClose, canClose])

  useEffect(() => {
    if (!isOpen) {
      return undefined
    }

    const previousActive =
      document.activeElement instanceof HTMLElement ? document.activeElement : null
    const previousOverflow = document.body.style.overflow
    document.body.style.overflow = 'hidden'

    const container = containerRef.current
    if (initialFocusRef?.current) {
      initialFocusRef.current.focus()
    } else {
      const focusables = getFocusableElements(container)
      if (focusables.length > 0) {
        focusables[0].focus()
      } else {
        container?.focus()
      }
    }

    const handleKeyDown = (event) => {
      if (event.key === 'Escape') {
        if (canCloseRef.current) {
          event.preventDefault()
          onCloseRef.current()
        }
        return
      }

      if (event.key !== 'Tab') {
        return
      }

      const focusables = getFocusableElements(containerRef.current)
      if (focusables.length === 0) {
        event.preventDefault()
        return
      }

      const first = focusables[0]
      const last = focusables[focusables.length - 1]
      const active = document.activeElement

      if (event.shiftKey) {
        if (active === first || !containerRef.current?.contains(active)) {
          event.preventDefault()
          last.focus()
        }
      } else if (active === last || !containerRef.current?.contains(active)) {
        event.preventDefault()
        first.focus()
      }
    }

    document.addEventListener('keydown', handleKeyDown)

    return () => {
      document.removeEventListener('keydown', handleKeyDown)
      document.body.style.overflow = previousOverflow
      if (previousActive && previousActive.isConnected) {
        previousActive.focus()
      }
    }
  }, [isOpen, containerRef, initialFocusRef])
}

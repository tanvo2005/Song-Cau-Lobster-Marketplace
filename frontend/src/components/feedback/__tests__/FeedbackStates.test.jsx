import { render, screen } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { describe, expect, it, vi } from 'vitest'
import { ErrorState, LoadingState } from '../index'

describe('shared feedback states', () => {
  it('renders an accessible LoadingState with default and custom Vietnamese messages', () => {
    const { rerender } = render(<LoadingState />)

    expect(screen.getByRole('status')).toHaveTextContent(/đang tải/i)
    expect(screen.getByRole('status')).toHaveAttribute('aria-live', 'polite')

    rerender(<LoadingState message="Đang kiểm tra phiên đăng nhập..." />)
    expect(screen.getByRole('status')).toHaveTextContent('Đang kiểm tra phiên đăng nhập...')
  })

  it('renders ErrorState as alert and triggers retry callback when provided', async () => {
    const user = userEvent.setup()
    const onRetry = vi.fn()

    render(
      <ErrorState
        title="Không có quyền truy cập"
        message="Bạn không có quyền thực hiện chức năng này."
        onRetry={onRetry}
      />,
    )

    const alert = screen.getByRole('alert')
    expect(alert).toHaveTextContent('Không có quyền truy cập')
    expect(alert).toHaveTextContent('Bạn không có quyền thực hiện chức năng này.')

    await user.click(screen.getByRole('button', { name: /thử lại/i }))
    expect(onRetry).toHaveBeenCalledTimes(1)
  })
})

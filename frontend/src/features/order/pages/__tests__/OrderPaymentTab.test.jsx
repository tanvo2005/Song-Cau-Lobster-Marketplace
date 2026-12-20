import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { OrderPaymentTab } from '../../components/OrderPaymentTab'
import { OrderEventTimelineTab } from '../../components/OrderEventTimelineTab'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

const SAMPLE_ORDER = {
  id: 301,
  code: 'ORD-20261221-AAA111',
  order_status: 'delivered',
  payment_status: 'unpaid',
  settlement_status: 'confirmed',
  estimated_total_vnd: 60000000,
}

describe('S5-09 OrderPaymentTab & OrderEventTimelineTab', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('shows mandatory offline-only notice with ZERO card/bank inputs, declares offline payment, and allows counterparty confirm without self-confirm', async () => {
    const user = userEvent.setup()
    const onOrderChanged = vi.fn()
    let payments = [
      {
        id: 11,
        order_id: 301,
        method: 'cash',
        amount: 10000000,
        paid_at: '2026-12-21T08:00:00Z',
        note: 'Đặt cọc tiền mặt',
        status: 'declared',
        declared_by: { id: 30, full_name: 'Trần Thương Lái' },
        confirmed_by: null,
        confirmed_at: null,
        can_current_user_respond: true,
        created_at: '2026-12-21T08:00:00Z',
      },
    ]
    let summary = {
      target_total_vnd: 60000000,
      confirmed_total_vnd: 0,
      remaining_vnd: 60000000,
      payment_status: 'unpaid',
    }

    vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/payments/11/confirm') && init?.method === 'POST') {
        payments = payments.map((p) =>
          p.id === 11 ? { ...p, status: 'confirmed', can_current_user_respond: false } : p,
        )
        summary = {
          target_total_vnd: 60000000,
          confirmed_total_vnd: 10000000,
          remaining_vnd: 50000000,
          payment_status: 'partial',
        }
        return Promise.resolve(jsonResponse({ message: 'Đã xác nhận nhận thanh toán ngoại tuyến.', data: payments[0] }))
      }
      if (url.includes('/payments') && init?.method === 'POST') {
        const body = JSON.parse(init.body)
        const created = {
          id: 12,
          order_id: 301,
          method: body.method,
          amount: body.amount,
          paid_at: '2026-12-21T09:00:00Z',
          note: body.note,
          status: 'declared',
          declared_by: { id: 20, full_name: 'Nguyễn Hộ Nuôi' },
          confirmed_by: null,
          confirmed_at: null,
          can_current_user_respond: false,
          created_at: '2026-12-21T09:00:00Z',
        }
        payments = [created, ...payments]
        return Promise.resolve(jsonResponse({ message: 'Đã khai báo thanh toán ngoại tuyến.', data: created }, 201))
      }
      return Promise.resolve(jsonResponse({ data: payments, summary }))
    })

    render(<OrderPaymentTab order={SAMPLE_ORDER} onOrderChanged={onOrderChanged} />)

    expect(await screen.findByText(/không xử lý giao dịch tiền và không lưu số thẻ hay tài khoản ngân hàng/i)).toBeInTheDocument()
    // Zero card/CVV/bank account inputs or online payment buttons
    expect(screen.queryByLabelText(/số thẻ|cvv|số tài khoản/i)).not.toBeInTheDocument()
    expect(screen.queryByRole('button', { name: /thanh toán trực tuyến|thanh toán online/i })).not.toBeInTheDocument()

    // Validate amount <= 0 focuses input
    const amountInput = screen.getByLabelText(/số tiền \(vnđ\)/i)
    await user.click(screen.getByRole('button', { name: /khai báo thanh toán/i }))
    expect(amountInput).toHaveFocus()

    // Declare valid offline payment
    await user.selectOptions(screen.getByLabelText(/phương thức thanh toán/i), 'bank_transfer')
    await user.type(amountInput, '20000000')
    await user.type(screen.getByLabelText(/ghi chú đối chiếu/i), 'Chuyển khoản trực tiếp ngoài hệ thống')
    await user.click(screen.getByRole('button', { name: /khai báo thanh toán/i }))

    expect(await screen.findByText(/đã khai báo thanh toán ngoại tuyến/i)).toBeInTheDocument()
    expect(onOrderChanged).toHaveBeenCalled()

    // Counterparty confirms item #11 via modal
    await user.click(screen.getByRole('button', { name: /xác nhận đã nhận/i }))
    const dialog = await screen.findByRole('dialog')
    await user.click(within(dialog).getByRole('button', { name: /xác nhận nhận tiền/i }))

    await waitFor(() => {
      expect(screen.getByText(/đã xác nhận nhận thanh toán ngoại tuyến/i)).toBeInTheDocument()
    })
  })

  it('renders unified OrderEventTimelineTab across order, settlement, and payment events with filter', async () => {
    const user = userEvent.setup()
    const events = [
      { id: 1, dimension: 'order', event_type: 'order.created', label: 'Khởi tạo đơn hàng từ thỏa thuận', actor: { full_name: 'Trần Thương Lái' }, created_at: '2026-12-21T08:00:00Z' },
      { id: 2, dimension: 'settlement', event_type: 'settlement.recorded', label: 'Ghi nhận số liệu cân thực tế & đối soát', actor: { full_name: 'Nguyễn Hộ Nuôi' }, created_at: '2026-12-21T09:00:00Z' },
      { id: 3, dimension: 'payment', event_type: 'payment.declared', label: 'Khai báo thanh toán ngoại tuyến', actor: { full_name: 'Trần Thương Lái' }, created_at: '2026-12-21T10:00:00Z' },
    ]

    vi.spyOn(globalThis, 'fetch').mockImplementation((input) => {
      const url = String(input)
      if (url.includes('dimension=payment')) {
        return Promise.resolve(jsonResponse({ data: [events[2]] }))
      }
      return Promise.resolve(jsonResponse({ data: events }))
    })

    render(<OrderEventTimelineTab order={SAMPLE_ORDER} />)

    expect(await screen.findByText('Khởi tạo đơn hàng từ thỏa thuận')).toBeInTheDocument()
    expect(screen.getByText('Ghi nhận số liệu cân thực tế & đối soát')).toBeInTheDocument()
    expect(screen.getByText('Khai báo thanh toán ngoại tuyến')).toBeInTheDocument()

    await user.selectOptions(screen.getByLabelText(/lọc nhóm sự kiện/i), 'payment')
    await waitFor(() => {
      expect(screen.queryByText('Khởi tạo đơn hàng từ thỏa thuận')).not.toBeInTheDocument()
    })
    expect(screen.getByText('Khai báo thanh toán ngoại tuyến')).toBeInTheDocument()
  })
})

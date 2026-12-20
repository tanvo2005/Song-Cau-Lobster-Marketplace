import { render, screen, waitFor, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { OrderSettlementTab } from '../../components/OrderSettlementTab'

function jsonResponse(payload, status = 200) {
  return new Response(JSON.stringify(payload), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

const SAMPLE_ORDER = {
  id: 301,
  code: 'ORD-20261221-AAA111',
  viewer_side: 'seller',
  agreed_quantity_kg: '30.000',
  agreed_unit_price: 850000,
  estimated_total_vnd: 25500000,
  order_status: 'delivered',
  payment_status: 'unpaid',
  settlement_status: 'not_started',
  settlement: null,
}

describe('S5-08 OrderSettlementTab', () => {
  beforeEach(() => {
    vi.restoreAllMocks()
  })

  afterEach(() => {
    vi.restoreAllMocks()
  })

  it('validates inputs with focus, calculates live formula 25 * 850000 = 21.250.000 đ, submits PUT settlement, confirms via modal, and renders revision history', async () => {
    const user = userEvent.setup()
    const onOrderChanged = vi.fn()
    let settlementData = null
    let revisionsData = []

    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation((input, init) => {
      const url = String(input)
      if (url.includes('/settlement/revisions')) {
        return Promise.resolve(jsonResponse({ data: revisionsData }))
      }
      if (url.includes('/settlement/confirm') && init?.method === 'POST') {
        settlementData = {
          ...settlementData,
          confirmations: {
            buyer: null,
            seller: { decision: 'confirmed', note: null, user_name: 'Nguyễn Hộ Nuôi', created_at: '2026-12-21T10:00:00Z' },
          },
        }
        return Promise.resolve(jsonResponse({ message: 'Đã xác nhận số liệu đối soát.', data: settlementData }))
      }
      if (url.includes('/settlement') && init?.method === 'PUT') {
        settlementData = {
          id: 55,
          order_id: 301,
          actual_weight_kg: '25.000',
          final_unit_price: 850000,
          adjustment_amount: 0,
          adjustment_note: null,
          final_amount: 21250000,
          revision_no: 1,
          confirmations: { buyer: null, seller: null },
        }
        revisionsData = [
          {
            revision_no: 1,
            event_type: 'settlement.recorded',
            actual_weight_kg: '25.000',
            final_unit_price: 850000,
            adjustment_amount: 0,
            final_amount: 21250000,
            recorded_by: 'Nguyễn Hộ Nuôi',
            recorded_at: '2026-12-21T09:00:00Z',
            confirmations: { buyer: null, seller: null },
          },
        ]
        return Promise.resolve(jsonResponse({ message: 'Đã lưu số liệu đối soát.', data: settlementData }))
      }
      if (url.includes('/settlement')) {
        return Promise.resolve(jsonResponse({ data: settlementData }))
      }
      return Promise.resolve(jsonResponse({ data: null }))
    })

    render(<OrderSettlementTab order={SAMPLE_ORDER} onOrderChanged={onOrderChanged} />)

    const weightInput = await screen.findByLabelText(/khối lượng cân thực tế/i)

    // Invalid <= 0 blocks submit and focuses weight input
    await user.clear(weightInput)
    await user.type(weightInput, '0')
    await user.click(screen.getByRole('button', { name: /lưu số liệu đối soát/i }))
    expect(weightInput).toHaveFocus()
    expect(fetchSpy.mock.calls.some(([u, o]) => String(u).includes('/settlement') && o?.method === 'PUT')).toBe(false)

    // Enter 25 kg * 850,000 = 21.250.000 đ
    await user.clear(weightInput)
    await user.type(weightInput, '25')
    const priceInput = screen.getByLabelText(/đơn giá cuối cùng/i)
    await user.clear(priceInput)
    await user.type(priceInput, '850000')

    expect(screen.getAllByText(/21\.250\.000/).length).toBeGreaterThan(0)
    expect(screen.getByText(/giá trị chính thức do hệ thống CSDL tính và lưu/i)).toBeInTheDocument()

    // Submit PUT settlement
    await user.click(screen.getByRole('button', { name: /lưu số liệu đối soát/i }))
    expect(await screen.findByText(/đã lưu số liệu đối soát/i)).toBeInTheDocument()
    expect(onOrderChanged).toHaveBeenCalled()

    // Confirm settlement via modal
    await user.click(screen.getByRole('button', { name: /xác nhận số liệu đối soát/i }))
    const dialog = await screen.findByRole('dialog')
    await user.click(within(dialog).getByRole('button', { name: /xác nhận đồng ý/i }))

    await waitFor(() => {
      expect(screen.getByText(/đã xác nhận số liệu đối soát/i)).toBeInTheDocument()
    })
    const historySection = screen.getByRole('region', { name: /lịch sử phiên bản đối soát/i })
    expect(within(historySection).getByText(/Phiên bản #1/i)).toBeInTheDocument()
  })
})

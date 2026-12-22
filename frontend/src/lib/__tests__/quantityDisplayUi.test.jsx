import { render, screen } from '@testing-library/react'
import { MemoryRouter } from 'react-router-dom'
import { describe, expect, it, vi } from 'vitest'
import { PublicSupplyCard } from '../../features/discovery/components/PublicSupplyCard'
import { QuotationFormModal } from '../../features/rfq/components/QuotationFormModal'
import { SupplyListingForm } from '../../features/supply/components/SupplyListingForm'
import { buildSupplyFormValues } from '../../features/supply/constants/supplyConstants'

describe('Vietnamese kg display and edit prefill on key UI components', () => {
  it('renders "52 kg" instead of "52.000 kg" on PublicSupplyCard', () => {
    render(
      <MemoryRouter>
        <PublicSupplyCard
          listing={{
            id: 10,
            title: 'Tôm hùm bông Xuân Đài',
            available_quantity_kg: '52.000',
            expected_quantity_kg: '1250.500',
            reference_price: 1200000,
            species: { id: 1, name: 'Tôm hùm bông' },
            size_grade: { id: 1, name: 'Loại 1' },
            area: { id: 1, name: 'Phường Xuân Đài' },
            farm: { id: 1, name: 'Hộ nuôi Xuân Đài', verification_status: 'verified' },
            cover_image: null,
          }}
        />
      </MemoryRouter>,
    )

    expect(screen.getByText('52 kg')).toBeInTheDocument()
    expect(screen.queryByText(/52\.000/)).not.toBeInTheDocument()
  })

  it('prefills compact Vietnamese values ("52", "52,5", "1250") when editing a supply listing', () => {
    const listingFixture = {
      title: 'Tôm hùm xanh',
      species_id: 1,
      expected_quantity_kg: '1250.000',
      available_quantity_kg: '52.500',
      reference_price: 950000,
    }
    const initial = buildSupplyFormValues(listingFixture)

    expect(initial.expected_quantity_kg).toBe('1250')
    expect(initial.available_quantity_kg).toBe('52,5')

    render(
      <SupplyListingForm
        mode="edit"
        initialListing={listingFixture}
        species={[{ id: 1, name: 'Tôm hùm xanh' }]}
        sizeGrades={[]}
        activeRafts={[]}
        onSubmit={vi.fn()}
      />,
    )

    expect(screen.getByLabelText(/Số lượng dự kiến/i)).toHaveValue('1250')
    expect(screen.getByLabelText(/Số lượng còn lại/i)).toHaveValue('52,5')
  })

  it('prefills compact quantity and displays Vietnamese kg inside QuotationFormModal', () => {
    render(
      <QuotationFormModal
        isOpen
        mode="initial"
        rfq={{
          id: 9,
          code: 'RFQ-20261221-TEST01',
          requested_quantity_kg: '52.000',
          target_unit_price: 1100000,
          listing: { title: 'Tôm hùm bông', available_quantity_kg: '1250.500' },
        }}
        onClose={vi.fn()}
        onSubmit={vi.fn()}
      />,
    )

    expect(screen.getByText('52 kg')).toBeInTheDocument()
    expect(screen.getByText(/1\.250,5 kg/)).toBeInTheDocument()
    expect(screen.queryByText(/52\.000/)).not.toBeInTheDocument()
    expect(screen.getByLabelText(/Số lượng có thể cung cấp/i)).toHaveValue('52')
  })
})

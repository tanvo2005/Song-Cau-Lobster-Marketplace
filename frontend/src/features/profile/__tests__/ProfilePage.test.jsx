import { MemoryRouter, Route, Routes } from 'react-router-dom'
import { render, screen, waitFor } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { clearToken, setToken } from '../../../lib/tokenStorage'
import { AuthProvider, ProtectedRoute, useAuth } from '../../auth'
import { ProfilePage } from '../index'

function HeaderUserProbe() {
  const { user } = useAuth()
  return <p data-testid="synced-user-name">{user?.full_name || 'none'}</p>
}

function renderProfilePage() {
  return render(
    <MemoryRouter initialEntries={['/ho-so']}>
      <AuthProvider>
        <HeaderUserProbe />
        <Routes>
          <Route element={<ProtectedRoute />}>
            <Route path="/ho-so" element={<ProfilePage />} />
          </Route>
          <Route path="/dang-nhap" element={<h1>Đăng nhập</h1>} />
        </Routes>
      </AuthProvider>
    </MemoryRouter>,
  )
}

function createProfileResponse({ user, traderProfile = null, message } = {}) {
  const body = {
    data: {
      user,
      trader_profile: traderProfile,
    },
  }
  if (message) {
    body.message = message
  }
  return new Response(JSON.stringify(body), { status: 200 })
}

const FARMER_USER = {
  id: 1,
  full_name: 'Nguyễn Văn Hải',
  email: 'hai.farmer@example.com',
  phone: '0901234567',
  status: 'active',
  role: { code: 'FARMER', name: 'Hộ nuôi' },
}

const TRADER_USER = {
  id: 2,
  full_name: 'Trần Thị Thu',
  email: 'thu.trader@example.com',
  phone: '0912345678',
  status: 'active',
  role: { code: 'TRADER', name: 'Thương lái / Người mua sỉ' },
}

describe('ProfilePage', () => {
  beforeEach(() => {
    clearToken()
    vi.restoreAllMocks()
  })

  it('loads farmer profile, shows read-only identity, and hides trader business fields', async () => {
    setToken('farmer-token')
    vi.spyOn(globalThis, 'fetch').mockImplementation(() => Promise.resolve(
      createProfileResponse({ user: FARMER_USER }),
    ))

    renderProfilePage()

    await waitFor(() => {
      expect(screen.getByDisplayValue('Nguyễn Văn Hải')).toBeInTheDocument()
    })

    expect(screen.getByRole('heading', { level: 1, name: /hồ sơ cá nhân/i })).toBeInTheDocument()
    expect(screen.getByText('hai.farmer@example.com')).toBeInTheDocument()
    expect(screen.getByText('Hộ nuôi')).toBeInTheDocument()
    expect(screen.getByText('Đang hoạt động')).toBeInTheDocument()
    expect(screen.getByDisplayValue('0901234567')).toBeInTheDocument()
    expect(screen.queryByLabelText(/tên cơ sở/i)).not.toBeInTheDocument()
    expect(screen.queryByLabelText(/địa chỉ/i)).not.toBeInTheDocument()
    expect(screen.queryByLabelText(/ghi chú/i)).not.toBeInTheDocument()
  })

  it('shows ErrorState with retry when loading profile fails and recovers on retry', async () => {
    const user = userEvent.setup()
    setToken('farmer-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(createProfileResponse({ user: FARMER_USER }))
      .mockResolvedValueOnce(
        new Response(JSON.stringify({ message: 'Máy chủ đang bận.' }), { status: 500 }),
      )
      .mockResolvedValueOnce(createProfileResponse({ user: FARMER_USER }))

    renderProfilePage()

    await waitFor(() => {
      expect(screen.getByRole('alert')).toHaveTextContent('Máy chủ đang bận.')
    })

    await user.click(screen.getByRole('button', { name: /thử lại/i }))

    await waitFor(() => {
      expect(screen.getByDisplayValue('Nguyễn Văn Hải')).toBeInTheDocument()
    })
  })

  it('updates trader personal and business profile, prevents double submit, and syncs AuthContext', async () => {
    const user = userEvent.setup()
    setToken('trader-token')
    let resolvePatch
    const fetchSpy = vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(
        createProfileResponse({
          user: TRADER_USER,
          traderProfile: {
            user_id: 2,
            business_name: 'Hải sản Cũ',
            address: 'Sông Cầu',
            note: 'Ghi chú cũ',
          },
        }),
      )
      .mockResolvedValueOnce(
        createProfileResponse({
          user: TRADER_USER,
          traderProfile: {
            user_id: 2,
            business_name: 'Hải sản Cũ',
            address: 'Sông Cầu',
            note: 'Ghi chú cũ',
          },
        }),
      )
      .mockImplementationOnce(
        () => new Promise((resolve) => {
          resolvePatch = resolve
        }),
      )

    renderProfilePage()

    await waitFor(() => {
      expect(screen.getByDisplayValue('Hải sản Cũ')).toBeInTheDocument()
    })

    const nameInput = screen.getByLabelText(/họ và tên/i)
    const phoneInput = screen.getByLabelText(/số điện thoại/i)
    const businessInput = screen.getByLabelText(/tên cơ sở/i)
    const addressInput = screen.getByLabelText(/địa chỉ/i)
    const noteInput = screen.getByLabelText(/ghi chú/i)

    await user.clear(nameInput)
    await user.type(nameInput, '  Trần Thị Thu Mới  ')
    await user.clear(phoneInput)
    await user.type(phoneInput, '0988 111.222')
    await user.clear(businessInput)
    await user.type(businessInput, 'Hải sản Xuân Đài')
    await user.clear(addressInput)
    await user.type(addressInput, 'Xuân Yên, Sông Cầu')
    await user.clear(noteInput)

    const saveButton = screen.getByRole('button', { name: /lưu thay đổi/i })
    await user.click(saveButton)

    expect(saveButton).toBeDisabled()
    const patchCall = fetchSpy.mock.calls.find(([, opts]) => opts?.method === 'PATCH')
    expect(patchCall).toBeDefined()
    expect(patchCall[0]).toMatch(/\/api\/v1\/me$/)
    expect(JSON.parse(patchCall[1].body)).toEqual({
      full_name: 'Trần Thị Thu Mới',
      phone: '0988111222',
      business_name: 'Hải sản Xuân Đài',
      address: 'Xuân Yên, Sông Cầu',
      note: '',
    })

    resolvePatch(
      createProfileResponse({
        user: { ...TRADER_USER, full_name: 'Trần Thị Thu Mới', phone: '0988111222' },
        traderProfile: {
          user_id: 2,
          business_name: 'Hải sản Xuân Đài',
          address: 'Xuân Yên, Sông Cầu',
          note: null,
        },
        message: 'Cập nhật hồ sơ thành công.',
      }),
    )

    await waitFor(() => {
      expect(screen.getByRole('status')).toHaveTextContent('Cập nhật hồ sơ thành công.')
    })
    expect(screen.getByTestId('synced-user-name')).toHaveTextContent('Trần Thị Thu Mới')
  })

  it('validates client-side, moves focus to first invalid field, and supports resetting edits', async () => {
    const user = userEvent.setup()
    setToken('farmer-token')
    const fetchSpy = vi.spyOn(globalThis, 'fetch').mockImplementation(() => Promise.resolve(
      createProfileResponse({ user: FARMER_USER }),
    ))

    renderProfilePage()

    await waitFor(() => {
      expect(screen.getByDisplayValue('Nguyễn Văn Hải')).toBeInTheDocument()
    })

    const nameInput = screen.getByLabelText(/họ và tên/i)
    const phoneInput = screen.getByLabelText(/số điện thoại/i)

    await user.clear(nameInput)
    await user.type(nameInput, 'A')
    await user.clear(phoneInput)
    await user.type(phoneInput, '123')

    const callsBeforeSubmit = fetchSpy.mock.calls.length
    await user.click(screen.getByRole('button', { name: /lưu thay đổi/i }))

    expect(fetchSpy.mock.calls.length).toBe(callsBeforeSubmit)
    expect(screen.getByText(/họ và tên phải có ít nhất 2 ký tự/i)).toBeInTheDocument()
    expect(screen.getByText(/số điện thoại không đúng định dạng/i)).toBeInTheDocument()
    expect(nameInput).toHaveFocus()

    await user.click(screen.getByRole('button', { name: /hoàn tác/i }))
    expect(nameInput).toHaveValue('Nguyễn Văn Hải')
    expect(phoneInput).toHaveValue('0901234567')
  })

  it('displays server 422 field errors and moves focus to the rejected input', async () => {
    const user = userEvent.setup()
    setToken('farmer-token')
    vi.spyOn(globalThis, 'fetch')
      .mockResolvedValueOnce(createProfileResponse({ user: FARMER_USER }))
      .mockResolvedValueOnce(createProfileResponse({ user: FARMER_USER }))
      .mockResolvedValueOnce(
        new Response(
          JSON.stringify({
            message: 'Dữ liệu gửi lên không hợp lệ.',
            errors: {
              phone: ['số điện thoại không đúng định dạng.'],
            },
          }),
          { status: 422 },
        ),
      )

    renderProfilePage()

    await waitFor(() => {
      expect(screen.getByDisplayValue('0901234567')).toBeInTheDocument()
    })

    const phoneInput = screen.getByLabelText(/số điện thoại/i)
    await user.clear(phoneInput)
    await user.type(phoneInput, '0909888777')
    await user.click(screen.getByRole('button', { name: /lưu thay đổi/i }))

    await waitFor(() => {
      expect(screen.getByText('số điện thoại không đúng định dạng.')).toBeInTheDocument()
    })
    expect(screen.getByRole('alert')).toHaveTextContent('Dữ liệu gửi lên không hợp lệ.')
    expect(phoneInput).toHaveAttribute('aria-invalid', 'true')
    expect(phoneInput).toHaveFocus()
  })
})

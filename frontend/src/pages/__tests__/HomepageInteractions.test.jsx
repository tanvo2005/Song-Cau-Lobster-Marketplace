import { beforeEach, describe, expect, it } from 'vitest'
import { render, screen, within } from '@testing-library/react'
import userEvent from '@testing-library/user-event'
import App from '../../App'

describe('public homepage interactions', () => {
  beforeEach(() => {
    window.history.replaceState({}, '', '/')
  })

  it('filters illustrative supply cards and announces an empty result', async () => {
    const user = userEvent.setup()
    render(<App />)

    expect(screen.getByRole('region', { name: 'Khám phá nguồn cung.' })).toBeInTheDocument()
    expect(screen.getAllByText('Nguồn cung minh họa')).toHaveLength(3)
    expect(screen.getByLabelText('Tìm nguồn cung theo loại tôm, kích thước hoặc khu vực')).toBeInTheDocument()
    expect(screen.getByLabelText('Lọc theo chủng loại')).toBeInTheDocument()

    await user.type(
      screen.getByRole('searchbox', {
        name: 'Tìm nguồn cung theo loại tôm, kích thước hoặc khu vực',
      }),
      'Đầm Cù Mông',
    )
    const filteredArticle = screen.getByRole('article')
    expect(screen.getAllByRole('article')).toHaveLength(1)
    expect(within(filteredArticle).getByRole('heading', { name: 'Tôm hùm bông' })).toBeInTheDocument()

    await user.clear(screen.getByRole('searchbox'))
    await user.selectOptions(screen.getByRole('combobox', { name: 'Lọc theo chủng loại' }), 'Tôm hùm xanh')
    const selectedArticle = screen.getByRole('article')
    expect(screen.getAllByRole('article')).toHaveLength(1)
    expect(within(selectedArticle).getByRole('heading', { name: 'Tôm hùm xanh' })).toBeInTheDocument()

    await user.selectOptions(screen.getByRole('combobox', { name: 'Lọc theo chủng loại' }), '')
    await user.type(screen.getByRole('searchbox'), 'không có nguồn nào khớp')
    expect(screen.getByRole('status')).toHaveTextContent('Không có nguồn cung phù hợp')
    expect(screen.queryByRole('article')).not.toBeInTheDocument()
  })

  it('opens and closes the mobile navigation with the keyboard', async () => {
    const user = userEvent.setup()
    render(<App />)

    const menuButton = screen.getByRole('button', { name: 'Mở menu' })
    menuButton.focus()
    await user.keyboard('{Enter}')
    expect(menuButton).toHaveAttribute('aria-expanded', 'true')
    expect(menuButton).toHaveAttribute('aria-controls', 'site-menu')

    await user.click(screen.getByRole('link', { name: 'Về chúng tôi' }))
    expect(menuButton).toHaveAttribute('aria-expanded', 'false')
  })

  it('closes the mobile navigation with Escape and restores focus', async () => {
    const user = userEvent.setup()
    render(<App />)

    const menuButton = screen.getByRole('button', { name: 'Mở menu' })
    menuButton.focus()
    await user.keyboard('{Enter}')
    await user.tab()

    expect(screen.getByRole('link', { name: 'Về chúng tôi' })).toHaveFocus()

    await user.keyboard('{Escape}')

    expect(menuButton).toHaveAttribute('aria-expanded', 'false')
    expect(menuButton).toHaveFocus()
  })
})

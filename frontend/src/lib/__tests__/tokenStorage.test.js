import { beforeEach, describe, expect, it, vi } from 'vitest'
import { AUTH_STORAGE_KEY } from '../../constants/auth'
import { clearToken, getToken, setToken } from '../tokenStorage'

describe('tokenStorage', () => {
  beforeEach(() => {
    window.localStorage.clear()
  })

  it('stores, reads, and clears the bearer token in localStorage', () => {
    expect(getToken()).toBeNull()

    setToken('secret-token-value')
    expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBe('secret-token-value')
    expect(getToken()).toBe('secret-token-value')

    clearToken()
    expect(window.localStorage.getItem(AUTH_STORAGE_KEY)).toBeNull()
    expect(getToken()).toBeNull()
  })

  it('clears storage when setToken receives an empty value', () => {
    setToken('initial-token')
    setToken('')
    expect(getToken()).toBeNull()

    setToken('another-token')
    setToken(null)
    expect(getToken()).toBeNull()
  })

  it('handles storage access errors safely without throwing', () => {
    const getSpy = vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('Storage disabled')
    })
    const setSpy = vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('Quota exceeded')
    })
    const removeSpy = vi.spyOn(Storage.prototype, 'removeItem').mockImplementation(() => {
      throw new Error('Storage disabled')
    })

    expect(() => getToken()).not.toThrow()
    expect(getToken()).toBeNull()
    expect(() => setToken('abc')).not.toThrow()
    expect(() => clearToken()).not.toThrow()

    getSpy.mockRestore()
    setSpy.mockRestore()
    removeSpy.mockRestore()
  })
})

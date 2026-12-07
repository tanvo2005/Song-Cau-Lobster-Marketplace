import { useCallback, useEffect, useMemo, useState } from 'react'
import { useLocation, useNavigate } from 'react-router-dom'
import { AUTH_MESSAGES, AUTH_STATUS } from '../../../constants/auth'
import { setHttpHandlers } from '../../../lib/httpClient'
import { clearToken, getToken, setToken } from '../../../lib/tokenStorage'
import { fetchCurrentUser, logoutSession } from '../api/authApi'
import { AuthContext } from './authContextStore'

/**
 * Provider quản lý trạng thái xác thực toàn ứng dụng và xử lý 401/403 tập trung.
 * @param {{ children: import('react').ReactNode }} props
 */
export function AuthProvider({ children }) {
  const navigate = useNavigate()
  const location = useLocation()
  const [user, setUser] = useState(null)
  const [traderProfile, setTraderProfile] = useState(null)
  const [status, setStatus] = useState(() => (getToken() ? AUTH_STATUS.LOADING : AUTH_STATUS.UNAUTHENTICATED))
  const [authNotice, setAuthNotice] = useState(null)
  const [forbiddenMessage, setForbiddenMessage] = useState(null)

  const clearSession = useCallback(() => {
    clearToken()
    setUser(null)
    setTraderProfile(null)
    setStatus(AUTH_STATUS.UNAUTHENTICATED)
  }, [])

  const setSession = useCallback(({ user: nextUser, token = null, traderProfile: nextTraderProfile = null }) => {
    if (token) {
      setToken(token)
    }

    setUser(nextUser ?? null)
    setTraderProfile(nextTraderProfile ?? null)
    setStatus(nextUser ? AUTH_STATUS.AUTHENTICATED : AUTH_STATUS.UNAUTHENTICATED)
    setAuthNotice(null)
    setForbiddenMessage(null)
  }, [])

  const clearAuthNotice = useCallback(() => {
    setAuthNotice(null)
  }, [])

  const clearForbiddenMessage = useCallback(() => {
    setForbiddenMessage(null)
  }, [])

  const handleUnauthorized = useCallback(() => {
    clearSession()
    setAuthNotice(AUTH_MESSAGES.sessionExpired)

    if (location.pathname !== '/dang-nhap') {
      navigate('/dang-nhap', { replace: true })
    }
  }, [clearSession, location.pathname, navigate])

  const handleForbidden = useCallback((error) => {
    setForbiddenMessage(error?.message || AUTH_MESSAGES.forbidden)
  }, [])

  useEffect(() => {
    setHttpHandlers({
      onUnauthorized: handleUnauthorized,
      onForbidden: handleForbidden,
    })

    return () => {
      setHttpHandlers({})
    }
  }, [handleForbidden, handleUnauthorized])

  const refreshUser = useCallback(async () => {
    const profile = await fetchCurrentUser()
    setUser(profile.user)
    setTraderProfile(profile.traderProfile)
    setStatus(AUTH_STATUS.AUTHENTICATED)
    return profile
  }, [])

  const logout = useCallback(async () => {
    try {
      if (getToken()) {
        await logoutSession().catch(() => null)
      }
    } finally {
      clearSession()
      setAuthNotice(null)
      setForbiddenMessage(null)
    }
  }, [clearSession])

  useEffect(() => {
    const existingToken = getToken()
    if (!existingToken) {
      setStatus(AUTH_STATUS.UNAUTHENTICATED)
      return undefined
    }

    const controller = new AbortController()
    let active = true

    setStatus(AUTH_STATUS.LOADING)

    fetchCurrentUser({
      signal: controller.signal,
      skipUnauthorizedHandler: true,
    })
      .then((profile) => {
        if (!active) {
          return
        }

        setUser(profile.user)
        setTraderProfile(profile.traderProfile)
        setStatus(AUTH_STATUS.AUTHENTICATED)
      })
      .catch((error) => {
        if (!active || (error && error.name === 'AbortError')) {
          return
        }

        // Token không còn hiệu lực hoặc tài khoản bị khóa: xóa token về trạng thái khách.
        if (error && (error.status === 401 || error.status === 403)) {
          clearSession()
        } else {
          setStatus(AUTH_STATUS.UNAUTHENTICATED)
        }
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [clearSession])

  const value = useMemo(
    () => ({
      user,
      traderProfile,
      status,
      isAuthenticated: status === AUTH_STATUS.AUTHENTICATED && user !== null,
      isLoading: status === AUTH_STATUS.LOADING,
      authNotice,
      forbiddenMessage,
      setSession,
      refreshUser,
      clearSession,
      logout,
      clearAuthNotice,
      clearForbiddenMessage,
    }),
    [
      authNotice,
      clearAuthNotice,
      clearForbiddenMessage,
      clearSession,
      forbiddenMessage,
      logout,
      refreshUser,
      setSession,
      status,
      traderProfile,
      user,
    ],
  )

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>
}

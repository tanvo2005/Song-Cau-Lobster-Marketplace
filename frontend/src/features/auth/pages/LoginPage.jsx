import { useEffect, useRef, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Link, Navigate, useLocation, useNavigate } from 'react-router-dom'
import { ErrorState, LoadingState } from '../../../components/feedback'
import { AUTH_MESSAGES, getRoleHomePath, resolveSafeInternalPath } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { loginAccount } from '../api/authApi'
import { useAuth } from '../hooks/useAuth'
import { validateLoginForm } from '../utils/loginValidation'
import { mapServerFieldErrors } from '../utils/registerValidation'

const FIRST_INVALID_INPUT_SELECTOR = 'input[aria-invalid="true"]'
const LOCKED_SUPPORT_GUIDANCE = 'Vui lòng liên hệ quản trị viên để được hỗ trợ.'

const INITIAL_VALUES = {
  email: '',
  password: '',
}

/**
 * Màn hình đăng nhập tài khoản (/dang-nhap).
 */
export function LoginPage() {
  const navigate = useNavigate()
  const location = useLocation()
  const { isAuthenticated, isLoading, user, authNotice, setSession, clearAuthNotice } = useAuth()
  const [values, setValues] = useState(INITIAL_VALUES)
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState(null)
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const [focusEmailRequestId, setFocusEmailRequestId] = useState(0)
  const formRef = useRef(null)
  const emailInputRef = useRef(null)

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_INPUT_SELECTOR)?.focus()
    }
  }, [focusRequestId])

  useEffect(() => {
    if (focusEmailRequestId > 0) {
      emailInputRef.current?.focus()
    }
  }, [focusEmailRequestId])

  if (isLoading) {
    return (
      <section className="auth-page page-container" aria-label="Đang kiểm tra trạng thái đăng nhập">
        <div className="auth-card">
          <LoadingState message="Đang kiểm tra phiên đăng nhập..." />
        </div>
      </section>
    )
  }

  if (isAuthenticated) {
    return <Navigate to={getRoleHomePath(user?.role?.code)} replace />
  }

  const updateField = (fieldName, nextValue) => {
    setValues((prev) => ({ ...prev, [fieldName]: nextValue }))
    if (fieldErrors[fieldName]) {
      setFieldErrors((prev) => {
        const next = { ...prev }
        delete next[fieldName]
        return next
      })
    }
    if (submitError) {
      setSubmitError(null)
    }
    if (authNotice) {
      clearAuthNotice()
    }
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateLoginForm(values)
    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError(null)
      setFocusRequestId((id) => id + 1)
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError(null)

    try {
      const result = await loginAccount(validation.payload)
      setSession({
        user: result.user,
        token: result.token,
        traderProfile: null,
      })
      const destination = resolveSafeInternalPath(
        location.state?.from,
        getRoleHomePath(result.user.role?.code),
      )
      navigate(destination, { replace: true })
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 422) {
          setFieldErrors(mapServerFieldErrors(error.errors))
          setFocusRequestId((id) => id + 1)
        } else if (error.status === 401) {
          setFocusEmailRequestId((id) => id + 1)
        }

        const isLockedOrInactive = error.status === 403
        const title = isLockedOrInactive
          ? 'Tài khoản không thể đăng nhập'
          : 'Không thể đăng nhập'
        const message = isLockedOrInactive
          ? `${error.message} ${LOCKED_SUPPORT_GUIDANCE}`
          : error.message
        setSubmitError({ title, message })
      } else {
        setSubmitError({
          title: 'Không thể đăng nhập',
          message: AUTH_MESSAGES.unknownError,
        })
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <section className="auth-page page-container" aria-labelledby="login-heading">
      <div className="auth-card">
        <div className="auth-card__header">
          <h1 id="login-heading">Đăng Nhập</h1>
          <p>
            Đăng nhập bằng email đã đăng ký để quản lý nguồn cung và giao dịch tôm hùm Sông Cầu.
          </p>
        </div>

        {authNotice ? (
          <p className="auth-notice" role="status">
            {authNotice}
          </p>
        ) : null}

        {submitError ? (
          <ErrorState title={submitError.title} message={submitError.message} />
        ) : null}

        <form ref={formRef} className="auth-form" noValidate onSubmit={handleSubmit}>
          <div className="auth-field">
            <label className="auth-field__label" htmlFor="login-email">
              Email
            </label>
            <input
              ref={emailInputRef}
              id="login-email"
              name="email"
              type="email"
              inputMode="email"
              autoComplete="email"
              autoCapitalize="none"
              spellCheck={false}
              value={values.email}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.email ? 'true' : undefined}
              aria-describedby={fieldErrors.email ? 'login-email-error' : undefined}
              onChange={(event) => updateField('email', event.target.value)}
            />
            {fieldErrors.email ? (
              <p className="auth-field__error" id="login-email-error">
                {fieldErrors.email}
              </p>
            ) : null}
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="login-password">
              Mật khẩu
            </label>
            <div className="auth-password-wrap">
              <input
                id="login-password"
                name="password"
                type={showPassword ? 'text' : 'password'}
                autoComplete="current-password"
                value={values.password}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.password ? 'true' : undefined}
                aria-describedby={fieldErrors.password ? 'login-password-error' : undefined}
                onChange={(event) => updateField('password', event.target.value)}
              />
              <button
                className="auth-password-toggle"
                type="button"
                disabled={isSubmitting}
                aria-label={showPassword ? 'Ẩn mật khẩu' : 'Hiện mật khẩu'}
                aria-pressed={showPassword}
                onClick={() => setShowPassword((visible) => !visible)}
              >
                {showPassword ? (
                  <EyeOff aria-hidden="true" focusable="false" />
                ) : (
                  <Eye aria-hidden="true" focusable="false" />
                )}
              </button>
            </div>
            {fieldErrors.password ? (
              <p className="auth-field__error" id="login-password-error">
                {fieldErrors.password}
              </p>
            ) : null}
          </div>

          <button className="button auth-submit-button" type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Đang đăng nhập...' : 'Đăng nhập'}
          </button>
        </form>

        <p className="auth-card__footer">
          Chưa có tài khoản? <Link to="/dang-ky">Đăng ký tài khoản</Link>
        </p>
      </div>
    </section>
  )
}

import { useEffect, useRef, useState } from 'react'
import { Eye, EyeOff } from 'lucide-react'
import { Link, Navigate, useNavigate } from 'react-router-dom'
import { ErrorState, LoadingState } from '../../../components/feedback'
import { AUTH_MESSAGES, getRoleHomePath } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { registerAccount } from '../api/authApi'
import { RoleSelector } from '../components/RoleSelector'
import { useAuth } from '../hooks/useAuth'
import { mapServerFieldErrors, validateRegisterForm } from '../utils/registerValidation'

// Trường lỗi đầu tiên theo thứ tự DOM: nhóm vai trò (radio), rồi các ô nhập.
const FIRST_INVALID_CONTROL_SELECTOR = 'input[aria-invalid="true"], fieldset[aria-invalid="true"] input'

const INITIAL_VALUES = {
  role: '',
  full_name: '',
  email: '',
  phone: '',
  password: '',
  password_confirmation: '',
}

/**
 * Màn hình đăng ký tài khoản theo vai trò (/dang-ky).
 */
export function RegisterPage() {
  const navigate = useNavigate()
  const { isAuthenticated, isLoading, user, setSession } = useAuth()
  const [values, setValues] = useState(INITIAL_VALUES)
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [showPassword, setShowPassword] = useState(false)
  const [showPasswordConfirmation, setShowPasswordConfirmation] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const formRef = useRef(null)

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_CONTROL_SELECTOR)?.focus()
    }
  }, [focusRequestId])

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
      setSubmitError('')
    }
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateRegisterForm(values)
    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError('')
      setFocusRequestId((id) => id + 1)
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError('')

    try {
      const result = await registerAccount(validation.payload)
      setSession({
        user: result.user,
        token: result.token,
        traderProfile: null,
      })
      navigate(getRoleHomePath(result.user.role?.code), { replace: true })
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 422) {
          setFieldErrors(mapServerFieldErrors(error.errors))
          setFocusRequestId((id) => id + 1)
        }
        setSubmitError(error.message)
      } else {
        setSubmitError(AUTH_MESSAGES.unknownError)
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <section className="auth-page page-container" aria-labelledby="register-heading">
      <div className="auth-card">
        <div className="auth-card__header">
          <h1 id="register-heading">Đăng Ký Tài Khoản</h1>
          <p>
            Tham gia SC-Lobster với vai trò phù hợp để giới thiệu nguồn cung hoặc kết nối thu mua tôm hùm Sông Cầu.
          </p>
        </div>

        {submitError ? (
          <ErrorState title="Không thể tạo tài khoản" message={submitError} />
        ) : null}

        <form ref={formRef} className="auth-form" noValidate onSubmit={handleSubmit}>
          <RoleSelector
            value={values.role}
            onChange={(roleCode) => updateField('role', roleCode)}
            error={fieldErrors.role}
            disabled={isSubmitting}
          />

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="register-full-name">
              Họ và tên
            </label>
            <input
              id="register-full-name"
              name="full_name"
              type="text"
              autoComplete="name"
              value={values.full_name}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.full_name ? 'true' : undefined}
              aria-describedby={fieldErrors.full_name ? 'register-full-name-error' : undefined}
              onChange={(event) => updateField('full_name', event.target.value)}
            />
            {fieldErrors.full_name ? (
              <p className="auth-field__error" id="register-full-name-error">
                {fieldErrors.full_name}
              </p>
            ) : null}
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="register-email">
              Email
            </label>
            <input
              id="register-email"
              name="email"
              type="email"
              autoComplete="email"
              value={values.email}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.email ? 'true' : undefined}
              aria-describedby={fieldErrors.email ? 'register-email-error' : undefined}
              onChange={(event) => updateField('email', event.target.value)}
            />
            {fieldErrors.email ? (
              <p className="auth-field__error" id="register-email-error">
                {fieldErrors.email}
              </p>
            ) : null}
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="register-phone">
              Số điện thoại
            </label>
            <input
              id="register-phone"
              name="phone"
              type="tel"
              autoComplete="tel"
              placeholder="Ví dụ: 0901234567"
              value={values.phone}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.phone ? 'true' : undefined}
              aria-describedby={fieldErrors.phone ? 'register-phone-error' : 'register-phone-hint'}
              onChange={(event) => updateField('phone', event.target.value)}
            />
            <p className="auth-field__hint" id="register-phone-hint">
              Dùng để liên hệ khi giao dịch; hỗ trợ đầu số 0 hoặc +84.
            </p>
            {fieldErrors.phone ? (
              <p className="auth-field__error" id="register-phone-error">
                {fieldErrors.phone}
              </p>
            ) : null}
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="register-password">
              Mật khẩu
            </label>
            <div className="auth-password-wrap">
              <input
                id="register-password"
                name="password"
                type={showPassword ? 'text' : 'password'}
                autoComplete="new-password"
                value={values.password}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.password ? 'true' : undefined}
                aria-describedby={
                  fieldErrors.password ? 'register-password-error' : 'register-password-hint'
                }
                onChange={(event) => updateField('password', event.target.value)}
              />
              <button
                className="auth-password-toggle"
                type="button"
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
            <p className="auth-field__hint" id="register-password-hint">
              Tối thiểu 8 ký tự, gồm ít nhất một chữ cái và một chữ số.
            </p>
            {fieldErrors.password ? (
              <p className="auth-field__error" id="register-password-error">
                {fieldErrors.password}
              </p>
            ) : null}
          </div>

          <div className="auth-field">
            <label className="auth-field__label" htmlFor="register-password-confirmation">
              Xác nhận mật khẩu
            </label>
            <div className="auth-password-wrap">
              <input
                id="register-password-confirmation"
                name="password_confirmation"
                type={showPasswordConfirmation ? 'text' : 'password'}
                autoComplete="new-password"
                value={values.password_confirmation}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.password_confirmation ? 'true' : undefined}
                aria-describedby={
                  fieldErrors.password_confirmation
                    ? 'register-password-confirmation-error'
                    : undefined
                }
                onChange={(event) => updateField('password_confirmation', event.target.value)}
              />
              <button
                className="auth-password-toggle"
                type="button"
                aria-label={
                  showPasswordConfirmation ? 'Ẩn mật khẩu xác nhận' : 'Hiện mật khẩu xác nhận'
                }
                aria-pressed={showPasswordConfirmation}
                onClick={() => setShowPasswordConfirmation((visible) => !visible)}
              >
                {showPasswordConfirmation ? (
                  <EyeOff aria-hidden="true" focusable="false" />
                ) : (
                  <Eye aria-hidden="true" focusable="false" />
                )}
              </button>
            </div>
            {fieldErrors.password_confirmation ? (
              <p className="auth-field__error" id="register-password-confirmation-error">
                {fieldErrors.password_confirmation}
              </p>
            ) : null}
          </div>

          <button className="button auth-submit-button" type="submit" disabled={isSubmitting}>
            {isSubmitting ? 'Đang tạo tài khoản...' : 'Tạo tài khoản'}
          </button>
        </form>

        <p className="auth-card__footer">
          Đã có tài khoản? <Link to="/dang-nhap">Đăng nhập</Link>
        </p>
      </div>
    </section>
  )
}


import { useCallback, useEffect, useRef, useState } from 'react'
import { ErrorState, LoadingState } from '../../../components/feedback'
import { AUTH_MESSAGES, ROLE_CODES } from '../../../constants/auth'
import { ApiError } from '../../../lib/httpClient'
import { fetchCurrentUser, useAuth } from '../../auth'
import { updateCurrentProfile } from '../api/profileApi'
import {
  PROFILE_LIMITS,
  USER_STATUS_LABELS,
  buildProfileFormValues,
  hasProfileChanges,
  mapProfileServerErrors,
  validateProfileForm,
} from '../utils/profileValidation'

const FIRST_INVALID_CONTROL_SELECTOR = 'input[aria-invalid="true"], textarea[aria-invalid="true"]'

/**
 * Trang xem và cập nhật hồ sơ cá nhân (/ho-so).
 */
export function ProfilePage() {
  const { setSession } = useAuth()
  const [profileUser, setProfileUser] = useState(null)
  const [values, setValues] = useState(() => buildProfileFormValues(null, null))
  const [initialValues, setInitialValues] = useState(() => buildProfileFormValues(null, null))
  const [isLoadingProfile, setIsLoadingProfile] = useState(true)
  const [loadError, setLoadError] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [successMessage, setSuccessMessage] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const formRef = useRef(null)

  const loadProfile = useCallback(async (signal) => {
    setIsLoadingProfile(true)
    setLoadError('')

    try {
      const result = await fetchCurrentUser({ signal })
      const nextValues = buildProfileFormValues(result.user, result.traderProfile)
      setProfileUser(result.user)
      setValues(nextValues)
      setInitialValues(nextValues)
      setSession({
        user: result.user,
        traderProfile: result.traderProfile,
      })
    } catch (error) {
      if (error && error.name === 'AbortError') {
        return
      }
      setLoadError(error instanceof ApiError ? error.message : AUTH_MESSAGES.unknownError)
    } finally {
      if (!signal?.aborted) {
        setIsLoadingProfile(false)
      }
    }
  }, [setSession])

  useEffect(() => {
    const controller = new AbortController()
    loadProfile(controller.signal)
    return () => controller.abort()
  }, [loadProfile])

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_CONTROL_SELECTOR)?.focus()
    }
  }, [focusRequestId])

  if (isLoadingProfile) {
    return (
      <section className="profile-page page-container" aria-label="Đang tải hồ sơ cá nhân">
        <div className="profile-container">
          <LoadingState message="Đang tải thông tin hồ sơ..." />
        </div>
      </section>
    )
  }

  if (loadError || !profileUser) {
    return (
      <section className="profile-page page-container" aria-labelledby="profile-error-heading">
        <div className="profile-container">
          <h1 className="sr-only" id="profile-error-heading">Hồ sơ cá nhân</h1>
          <ErrorState
            title="Không thể tải hồ sơ cá nhân"
            message={loadError || AUTH_MESSAGES.unknownError}
            onRetry={() => loadProfile()}
          />
        </div>
      </section>
    )
  }

  const isTrader = profileUser.role?.code === ROLE_CODES.TRADER
  const isDirty = hasProfileChanges(values, initialValues, isTrader)
  const statusLabel = USER_STATUS_LABELS[profileUser.status] || profileUser.status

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
    if (successMessage) {
      setSuccessMessage('')
    }
  }

  const handleReset = () => {
    setValues(initialValues)
    setFieldErrors({})
    setSubmitError('')
    setSuccessMessage('')
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateProfileForm(values, isTrader)
    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError('')
      setSuccessMessage('')
      setFocusRequestId((id) => id + 1)
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError('')
    setSuccessMessage('')

    try {
      const result = await updateCurrentProfile(validation.payload)
      const savedValues = buildProfileFormValues(result.user, result.traderProfile)
      setProfileUser(result.user)
      setValues(savedValues)
      setInitialValues(savedValues)
      setSession({
        user: result.user,
        traderProfile: result.traderProfile,
      })
      setSuccessMessage(result.message)
    } catch (error) {
      if (error instanceof ApiError) {
        if (error.status === 422) {
          setFieldErrors(mapProfileServerErrors(error.errors))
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
    <section className="profile-page page-container" aria-labelledby="profile-heading">
      <div className="profile-container">
        <header className="dashboard-header">
          <h1 id="profile-heading">Hồ sơ cá nhân</h1>
          <p className="dashboard-header__greeting">
            Cập nhật thông tin liên hệ để đối tác trao đổi giao dịch tôm hùm Sông Cầu thuận tiện.
          </p>
        </header>

        <dl className="profile-summary" aria-label="Thông tin tài khoản">
          <div>
            <dt>Email đăng nhập</dt>
            <dd>{profileUser.email}</dd>
          </div>
          <div>
            <dt>Vai trò</dt>
            <dd>{profileUser.role?.name}</dd>
          </div>
          <div>
            <dt>Trạng thái</dt>
            <dd>{statusLabel}</dd>
          </div>
        </dl>

        {successMessage ? (
          <p className="auth-notice" role="status">
            {successMessage}
          </p>
        ) : null}

        {submitError ? (
          <ErrorState title="Không thể cập nhật hồ sơ" message={submitError} />
        ) : null}

        <form ref={formRef} className="auth-form" noValidate onSubmit={handleSubmit}>
          <fieldset className="profile-fieldset">
            <legend className="profile-fieldset__legend">Thông tin cơ bản</legend>

            <div className="auth-field">
              <label className="auth-field__label" htmlFor="profile-full-name">
                Họ và tên
              </label>
              <input
                id="profile-full-name"
                name="full_name"
                type="text"
                autoComplete="name"
                value={values.full_name}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.full_name ? 'true' : undefined}
                aria-describedby={fieldErrors.full_name ? 'profile-full-name-error' : undefined}
                onChange={(event) => updateField('full_name', event.target.value)}
              />
              {fieldErrors.full_name ? (
                <p className="auth-field__error" id="profile-full-name-error">
                  {fieldErrors.full_name}
                </p>
              ) : null}
            </div>

            <div className="auth-field">
              <label className="auth-field__label" htmlFor="profile-phone">
                Số điện thoại
              </label>
              <input
                id="profile-phone"
                name="phone"
                type="tel"
                inputMode="tel"
                autoComplete="tel"
                value={values.phone}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.phone ? 'true' : undefined}
                aria-describedby={fieldErrors.phone ? 'profile-phone-error' : 'profile-phone-hint'}
                onChange={(event) => updateField('phone', event.target.value)}
              />
              <p className="auth-field__hint" id="profile-phone-hint">
                Số điện thoại dùng để liên hệ trực tiếp khi giao dịch (đầu số 0 hoặc +84).
              </p>
              {fieldErrors.phone ? (
                <p className="auth-field__error" id="profile-phone-error">
                  {fieldErrors.phone}
                </p>
              ) : null}
            </div>
          </fieldset>

          {isTrader ? (
            <fieldset className="profile-fieldset">
              <legend className="profile-fieldset__legend">Hồ sơ kinh doanh</legend>

              <div className="auth-field">
                <label className="auth-field__label" htmlFor="profile-business-name">
                  Tên cơ sở / đơn vị thu mua
                </label>
                <input
                  id="profile-business-name"
                  name="business_name"
                  type="text"
                  autoComplete="organization"
                  placeholder="Ví dụ: Vựa hải sản Xuân Đài"
                  value={values.business_name}
                  disabled={isSubmitting}
                  aria-invalid={fieldErrors.business_name ? 'true' : undefined}
                  aria-describedby={
                    fieldErrors.business_name ? 'profile-business-name-error' : undefined
                  }
                  onChange={(event) => updateField('business_name', event.target.value)}
                />
                {fieldErrors.business_name ? (
                  <p className="auth-field__error" id="profile-business-name-error">
                    {fieldErrors.business_name}
                  </p>
                ) : null}
              </div>

              <div className="auth-field">
                <label className="auth-field__label" htmlFor="profile-address">
                  Địa chỉ
                </label>
                <input
                  id="profile-address"
                  name="address"
                  type="text"
                  autoComplete="street-address"
                  placeholder="Ví dụ: Phường Xuân Yên, Sông Cầu, Phú Yên"
                  value={values.address}
                  disabled={isSubmitting}
                  aria-invalid={fieldErrors.address ? 'true' : undefined}
                  aria-describedby={fieldErrors.address ? 'profile-address-error' : undefined}
                  onChange={(event) => updateField('address', event.target.value)}
                />
                {fieldErrors.address ? (
                  <p className="auth-field__error" id="profile-address-error">
                    {fieldErrors.address}
                  </p>
                ) : null}
              </div>

              <div className="auth-field">
                <div className="auth-field__label-row">
                  <label className="auth-field__label" htmlFor="profile-note">
                    Ghi chú giao dịch
                  </label>
                  <span className="auth-field__counter">
                    {values.note.length}/{PROFILE_LIMITS.NOTE_MAX}
                  </span>
                </div>
                <textarea
                  id="profile-note"
                  name="note"
                  rows={4}
                  placeholder="Khung giờ thu mua, quy cách ưu tiên hoặc ghi chú thêm (không bắt buộc)..."
                  value={values.note}
                  disabled={isSubmitting}
                  aria-invalid={fieldErrors.note ? 'true' : undefined}
                  aria-describedby={fieldErrors.note ? 'profile-note-error' : undefined}
                  onChange={(event) => updateField('note', event.target.value)}
                />
                {fieldErrors.note ? (
                  <p className="auth-field__error" id="profile-note-error">
                    {fieldErrors.note}
                  </p>
                ) : null}
              </div>
            </fieldset>
          ) : null}

          <div className="profile-actions">
            <button
              className="button"
              type="submit"
              disabled={isSubmitting || !isDirty}
            >
              {isSubmitting ? 'Đang lưu...' : 'Lưu thay đổi'}
            </button>
            <button
              className="button button--outline"
              type="button"
              disabled={isSubmitting || !isDirty}
              onClick={handleReset}
            >
              Hoàn tác
            </button>
          </div>
        </form>
      </div>
    </section>
  )
}

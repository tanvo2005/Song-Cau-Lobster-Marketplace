import { useEffect, useRef, useState } from 'react'
import { AlertCircle, CheckCircle2 } from 'lucide-react'
import {
  FARM_LIMITS,
  buildFarmFormValues,
  buildFarmPatchPayload,
  hasFarmChanges,
  mapServerFieldErrors,
  validateFarmForm,
} from '../constants/farmConstants'

const FARM_FIELDS = ['name', 'representative_name', 'phone', 'area_id', 'address', 'description']
const FIRST_INVALID_SELECTOR =
  'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]'

/**
 * Biểu mẫu khai báo (POST) và cập nhật (PATCH) hồ sơ hộ nuôi.
 * Không chứa nút xóa hộ và không gửi các trường khóa (owner_user_id, verification_status, verified_at).
 * @param {{ mode: 'create' | 'edit', initialFarm?: Record<string, unknown> | null, areas: Array<{ id: number, name: string }>, onSubmit: (payload: Record<string, unknown>) => Promise<{ farm: Record<string, unknown> | null, message: string }>, onCancel?: () => void, successMessage?: string, onClearSuccess?: () => void }} props
 */
export function FarmForm({
  mode,
  initialFarm = null,
  areas,
  onSubmit,
  onCancel,
  successMessage = '',
  onClearSuccess,
}) {
  const [values, setValues] = useState(() => buildFarmFormValues(initialFarm))
  const [initialValues, setInitialValues] = useState(() => buildFarmFormValues(initialFarm))
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const formRef = useRef(null)

  useEffect(() => {
    const synced = buildFarmFormValues(initialFarm)
    setValues(synced)
    setInitialValues(synced)
  }, [initialFarm])

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_SELECTOR)?.focus()
    }
  }, [focusRequestId])

  const isDirty = mode === 'create' ? true : hasFarmChanges(values, initialValues)

  const handleFieldChange = (field, nextValue) => {
    setValues((prev) => ({ ...prev, [field]: nextValue }))
    if (fieldErrors[field]) {
      setFieldErrors((prev) => {
        const next = { ...prev }
        delete next[field]
        return next
      })
    }
    if (submitError) {
      setSubmitError('')
    }
    if (successMessage && onClearSuccess) {
      onClearSuccess()
    }
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateFarmForm(values, areas)
    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError('')
      setFocusRequestId((id) => id + 1)
      return
    }

    const payload =
      mode === 'edit' ? buildFarmPatchPayload(validation.payload, initialValues) : validation.payload

    if (mode === 'edit' && Object.keys(payload).length === 0) {
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError('')

    try {
      const result = await onSubmit(payload)
      if (result?.farm) {
        const nextInitial = buildFarmFormValues(result.farm)
        setValues(nextInitial)
        setInitialValues(nextInitial)
      }
    } catch (error) {
      if (error && error.status === 422) {
        setFieldErrors(mapServerFieldErrors(error.errors, FARM_FIELDS))
        setFocusRequestId((id) => id + 1)
      }
      setSubmitError(error?.message || 'Không thể lưu hồ sơ hộ nuôi. Vui lòng thử lại.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="farm-card">
      <form ref={formRef} className="farm-stack" noValidate onSubmit={handleSubmit}>
        {successMessage ? (
          <div className="farm-notice farm-notice--success" role="status" aria-live="polite">
            <CheckCircle2 className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{successMessage}</span>
          </div>
        ) : null}

        {submitError ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <AlertCircle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
            <span>{submitError}</span>
          </div>
        ) : null}

        <div className="farm-form-grid farm-form-grid--two">
          <div className="farm-field farm-form-grid__full">
            <label className="farm-field__label" htmlFor="farm-name">
              Tên hộ nuôi
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="farm-name"
              name="name"
              type="text"
              autoComplete="organization"
              className="farm-input"
              placeholder="Ví dụ: Hộ nuôi Tôm hùm Xuân Đài"
              value={values.name}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.name ? 'true' : undefined}
              aria-describedby={fieldErrors.name ? 'farm-name-error' : undefined}
              onChange={(event) => handleFieldChange('name', event.target.value)}
            />
            {fieldErrors.name ? (
              <p className="farm-field__error" id="farm-name-error">
                {fieldErrors.name}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="farm-representative-name">
              Người đại diện
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="farm-representative-name"
              name="representative_name"
              type="text"
              autoComplete="name"
              className="farm-input"
              placeholder="Ví dụ: Nguyễn Văn Hải"
              value={values.representative_name}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.representative_name ? 'true' : undefined}
              aria-describedby={
                fieldErrors.representative_name ? 'farm-representative-name-error' : undefined
              }
              onChange={(event) => handleFieldChange('representative_name', event.target.value)}
            />
            {fieldErrors.representative_name ? (
              <p className="farm-field__error" id="farm-representative-name-error">
                {fieldErrors.representative_name}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="farm-phone">
              Số điện thoại liên hệ
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="farm-phone"
              name="phone"
              type="tel"
              inputMode="tel"
              autoComplete="tel"
              className="farm-input"
              placeholder="0905123456 hoặc +84905123456"
              value={values.phone}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.phone ? 'true' : undefined}
              aria-describedby={fieldErrors.phone ? 'farm-phone-error' : undefined}
              onChange={(event) => handleFieldChange('phone', event.target.value)}
            />
            {fieldErrors.phone ? (
              <p className="farm-field__error" id="farm-phone-error">
                {fieldErrors.phone}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="farm-area-id">
              Khu vực nuôi
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <select
              id="farm-area-id"
              name="area_id"
              className="farm-input"
              value={values.area_id}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.area_id ? 'true' : undefined}
              aria-describedby={fieldErrors.area_id ? 'farm-area-id-error' : undefined}
              onChange={(event) => handleFieldChange('area_id', event.target.value)}
            >
              <option value="">Chọn phường / xã Sông Cầu</option>
              {areas.map((area) => (
                <option key={area.id} value={String(area.id)}>
                  {area.name}
                </option>
              ))}
            </select>
            {fieldErrors.area_id ? (
              <p className="farm-field__error" id="farm-area-id-error">
                {fieldErrors.area_id}
              </p>
            ) : null}
          </div>

          <div className="farm-field farm-form-grid__full">
            <label className="farm-field__label" htmlFor="farm-address">
              Địa chỉ chi tiết
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="farm-address"
              name="address"
              type="text"
              autoComplete="street-address"
              className="farm-input"
              placeholder="Thôn / Khu phố, Phường / Xã..."
              value={values.address}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.address ? 'true' : undefined}
              aria-describedby={fieldErrors.address ? 'farm-address-error' : undefined}
              onChange={(event) => handleFieldChange('address', event.target.value)}
            />
            {fieldErrors.address ? (
              <p className="farm-field__error" id="farm-address-error">
                {fieldErrors.address}
              </p>
            ) : null}
          </div>

          <div className="farm-field farm-form-grid__full">
            <div className="farm-field__label-row">
              <label className="farm-field__label" htmlFor="farm-description">
                Giới thiệu hộ nuôi
              </label>
              <span className="farm-field__counter">
                {values.description.length}/{FARM_LIMITS.DESCRIPTION_MAX}
              </span>
            </div>
            <textarea
              id="farm-description"
              name="description"
              rows={4}
              className="farm-input"
              placeholder="Mô tả kinh nghiệm nuôi tôm hùm, điều kiện lồng bè hoặc thế mạnh của hộ nuôi (không bắt buộc)..."
              value={values.description}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.description ? 'true' : undefined}
              aria-describedby={fieldErrors.description ? 'farm-description-error' : undefined}
              onChange={(event) => handleFieldChange('description', event.target.value)}
            />
            {fieldErrors.description ? (
              <p className="farm-field__error" id="farm-description-error">
                {fieldErrors.description}
              </p>
            ) : null}
          </div>
        </div>

        <div className="farm-actions">
          {mode === 'create' && onCancel ? (
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              disabled={isSubmitting}
              onClick={onCancel}
            >
              Quay lại
            </button>
          ) : null}

          <button
            type="submit"
            className="farm-btn farm-btn--primary"
            disabled={isSubmitting || (mode === 'edit' && !isDirty)}
          >
            {isSubmitting
              ? 'Đang lưu...'
              : mode === 'create'
                ? 'Lưu hồ sơ hộ nuôi'
                : 'Cập nhật hồ sơ'}
          </button>
        </div>
      </form>
    </div>
  )
}

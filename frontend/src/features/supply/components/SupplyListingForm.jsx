import { useEffect, useRef, useState } from 'react'
import { AlertCircle, AlertTriangle, CheckCircle2, Info } from 'lucide-react'
import { mapServerFieldErrors } from '../../farm/constants/farmConstants'
import {
  MODERATION_SENSITIVE_STATUSES,
  REFERENCE_PRICE_DISCLAIMER,
  SUPPLY_LIMITS,
  buildSupplyFormValues,
  buildSupplyPatchPayload,
  hasSupplyFormChanges,
  validateSupplyForm,
} from '../constants/supplyConstants'

const SUPPLY_FIELDS = [
  'title',
  'description',
  'species_id',
  'size_grade_id',
  'raft_id',
  'expected_quantity_kg',
  'available_quantity_kg',
  'reference_price',
  'expected_harvest_date',
]
const FIRST_INVALID_SELECTOR =
  'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]'

/**
 * Biểu mẫu tạo tin nháp (POST) và sửa tin nguồn cung (PATCH).
 * Khóa read-only khi tin ở pending_review / closed / hidden và hiển thị cảnh báo ADR-0004 khi tin đang open / sold_out.
 * @param {{ mode: 'create' | 'edit', initialListing?: Record<string, unknown> | null, isReadOnly?: boolean, species: Array<{ id: number, name: string }>, sizeGrades: Array<{ id: number, name: string }>, activeRafts: Array<{ id: number, code: string, name?: string | null, area?: { name?: string } | null }>, onSubmit: (payload: Record<string, unknown>) => Promise<void>, successMessage?: string, onClearSuccess?: () => void }} props
 */
export function SupplyListingForm({
  mode,
  initialListing = null,
  isReadOnly = false,
  species,
  sizeGrades,
  activeRafts,
  onSubmit,
  successMessage = '',
  onClearSuccess,
}) {
  const [values, setValues] = useState(() => buildSupplyFormValues(initialListing))
  const [initialValues, setInitialValues] = useState(() => buildSupplyFormValues(initialListing))
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const formRef = useRef(null)

  useEffect(() => {
    const synced = buildSupplyFormValues(initialListing)
    setValues(synced)
    setInitialValues(synced)
  }, [initialListing])

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_SELECTOR)?.focus()
    }
  }, [focusRequestId])

  const isDirty = mode === 'create' ? true : hasSupplyFormChanges(values, initialValues)
  const isDisabled = isReadOnly || isSubmitting
  const listingStatus = String(initialListing?.status || 'draft')
  const showModerationWarning = mode === 'edit' && MODERATION_SENSITIVE_STATUSES.has(listingStatus)

  const attachedRaft = initialListing?.raft || null
  const attachedInactiveRaft =
    attachedRaft &&
    attachedRaft.status === 'inactive' &&
    !activeRafts.some((r) => Number(r.id) === Number(attachedRaft.id))
      ? attachedRaft
      : null

  const selectedRaftObj = activeRafts.find((r) => String(r.id) === values.raft_id) || null
  const derivedAreaName =
    selectedRaftObj?.area?.name ||
    (values.raft_id === '' ? initialListing?.area?.name : '') ||
    initialListing?.area?.name ||
    'Tự động lấy từ bè nuôi hoặc hồ sơ hộ nuôi'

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
    if (isDisabled) {
      return
    }

    const validation = validateSupplyForm(values, {
      species,
      sizeGrades,
      rafts: activeRafts,
    })

    if (!validation.isValid) {
      setFieldErrors(validation.errors)
      setSubmitError('')
      setFocusRequestId((id) => id + 1)
      return
    }

    const payload =
      mode === 'edit'
        ? buildSupplyPatchPayload(validation.payload, initialValues)
        : validation.payload

    if (mode === 'edit' && Object.keys(payload).length === 0) {
      return
    }

    setIsSubmitting(true)
    setFieldErrors({})
    setSubmitError('')

    try {
      await onSubmit(payload)
    } catch (error) {
      if (error && error.status === 422) {
        setFieldErrors(mapServerFieldErrors(error.errors, SUPPLY_FIELDS))
        setFocusRequestId((id) => id + 1)
      }
      setSubmitError(error?.message || 'Không thể lưu tin đăng nguồn cung. Vui lòng thử lại.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <section className="farm-card farm-stack" aria-labelledby="supply-form-heading">
      <h2 id="supply-form-heading" className="farm-card__heading">
        {mode === 'create' ? 'Thông tin tin đăng nguồn cung' : 'Chi tiết tin đăng nguồn cung'}
      </h2>

      {showModerationWarning ? (
        <div className="farm-notice farm-notice--warning">
          <AlertTriangle
            className="farm-notice__icon"
            size={18}
            aria-hidden="true"
            focusable="false"
          />
          <span>
            Tin đang ở trạng thái <strong>{listingStatus === 'open' ? 'Đang mở' : 'Tạm hết'}</strong>.
            Cập nhật số lượng hoặc ngày thu hoạch sẽ giữ nguyên trạng thái; nếu sửa tiêu đề, mô tả,
            loài, kích cỡ, bè nuôi hoặc giá tham khảo, tin sẽ tự chuyển về{' '}
            <strong>Chờ duyệt</strong> để quản trị viên kiểm tra lại.
          </span>
        </div>
      ) : null}

      {isReadOnly ? (
        <div className="farm-notice farm-notice--mint">
          <Info className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
          <span>
            Tin đăng ở trạng thái hiện tại chỉ có thể xem, không thể chỉnh sửa nội dung hoặc hình ảnh.
          </span>
        </div>
      ) : null}

      <form ref={formRef} className="farm-stack" noValidate onSubmit={handleSubmit}>
        {successMessage ? (
          <div className="farm-notice farm-notice--success" role="status" aria-live="polite">
            <CheckCircle2
              className="farm-notice__icon"
              size={18}
              aria-hidden="true"
              focusable="false"
            />
            <span>{successMessage}</span>
          </div>
        ) : null}

        {submitError ? (
          <div className="farm-notice farm-notice--danger" role="alert">
            <AlertCircle
              className="farm-notice__icon"
              size={18}
              aria-hidden="true"
              focusable="false"
            />
            <span>{submitError}</span>
          </div>
        ) : null}

        <div className="farm-form-grid farm-form-grid--two">
          <div className="farm-field farm-form-grid__full">
            <label className="farm-field__label" htmlFor="supply-title">
              Tiêu đề tin đăng
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="supply-title"
              name="title"
              type="text"
              className="farm-input"
              placeholder="Ví dụ: Tôm hùm xanh loại 1 vịnh Xuân Đài thu hoạch tháng 12"
              value={values.title}
              disabled={isDisabled}
              aria-invalid={fieldErrors.title ? 'true' : undefined}
              aria-describedby={fieldErrors.title ? 'supply-title-error' : undefined}
              onChange={(event) => handleFieldChange('title', event.target.value)}
            />
            {fieldErrors.title ? (
              <p id="supply-title-error" className="farm-field__error" role="alert">
                {fieldErrors.title}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-species">
              Loại tôm hùm
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <select
              id="supply-species"
              name="species_id"
              className="farm-input"
              value={values.species_id}
              disabled={isDisabled}
              aria-invalid={fieldErrors.species_id ? 'true' : undefined}
              aria-describedby={fieldErrors.species_id ? 'supply-species-error' : undefined}
              onChange={(event) => handleFieldChange('species_id', event.target.value)}
            >
              <option value="">Chọn loại tôm hùm</option>
              {species.map((item) => (
                <option key={item.id} value={String(item.id)}>
                  {item.name}
                </option>
              ))}
            </select>
            {fieldErrors.species_id ? (
              <p id="supply-species-error" className="farm-field__error" role="alert">
                {fieldErrors.species_id}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-size-grade">
              Phân hạng kích cỡ
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <select
              id="supply-size-grade"
              name="size_grade_id"
              className="farm-input"
              value={values.size_grade_id}
              disabled={isDisabled}
              aria-invalid={fieldErrors.size_grade_id ? 'true' : undefined}
              aria-describedby={fieldErrors.size_grade_id ? 'supply-size-grade-error' : undefined}
              onChange={(event) => handleFieldChange('size_grade_id', event.target.value)}
            >
              <option value="">Chọn phân hạng trọng lượng</option>
              {sizeGrades.map((grade) => (
                <option key={grade.id} value={String(grade.id)}>
                  {grade.name}
                </option>
              ))}
            </select>
            {fieldErrors.size_grade_id ? (
              <p id="supply-size-grade-error" className="farm-field__error" role="alert">
                {fieldErrors.size_grade_id}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-raft">
              Bè nuôi (tùy chọn)
            </label>
            <select
              id="supply-raft"
              name="raft_id"
              className="farm-input"
              value={values.raft_id}
              disabled={isDisabled}
              aria-invalid={fieldErrors.raft_id ? 'true' : undefined}
              aria-describedby={fieldErrors.raft_id ? 'supply-raft-hint supply-raft-error' : 'supply-raft-hint'}
              onChange={(event) => handleFieldChange('raft_id', event.target.value)}
            >
              <option value="">Không gắn bè (lấy khu vực từ hộ nuôi)</option>
              {attachedInactiveRaft ? (
                <option value={String(attachedInactiveRaft.id)} disabled>
                  {attachedInactiveRaft.code} (Ngừng sử dụng — hãy chọn bè khác)
                </option>
              ) : null}
              {activeRafts.map((raft) => (
                <option key={raft.id} value={String(raft.id)}>
                  {raft.name ? `${raft.code} — ${raft.name}` : raft.code}
                </option>
              ))}
            </select>
            <p id="supply-raft-hint" className="farm-field__hint">
              Khu vực công khai suy ra tự động: {derivedAreaName}.
            </p>
            {fieldErrors.raft_id ? (
              <p id="supply-raft-error" className="farm-field__error" role="alert">
                {fieldErrors.raft_id}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-harvest-date">
              Ngày dự kiến thu hoạch
            </label>
            <input
              id="supply-harvest-date"
              name="expected_harvest_date"
              type="date"
              className="farm-input"
              value={values.expected_harvest_date}
              disabled={isDisabled}
              aria-invalid={fieldErrors.expected_harvest_date ? 'true' : undefined}
              aria-describedby={
                fieldErrors.expected_harvest_date ? 'supply-harvest-date-error' : undefined
              }
              onChange={(event) => handleFieldChange('expected_harvest_date', event.target.value)}
            />
            {fieldErrors.expected_harvest_date ? (
              <p id="supply-harvest-date-error" className="farm-field__error" role="alert">
                {fieldErrors.expected_harvest_date}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-expected-qty">
              Số lượng dự kiến (kg)
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="supply-expected-qty"
              name="expected_quantity_kg"
              type="text"
              inputMode="decimal"
              className="farm-input"
              placeholder="Ví dụ: 150.500"
              value={values.expected_quantity_kg}
              disabled={isDisabled}
              aria-invalid={fieldErrors.expected_quantity_kg ? 'true' : undefined}
              aria-describedby={
                fieldErrors.expected_quantity_kg ? 'supply-expected-qty-error' : undefined
              }
              onChange={(event) => handleFieldChange('expected_quantity_kg', event.target.value)}
            />
            {fieldErrors.expected_quantity_kg ? (
              <p id="supply-expected-qty-error" className="farm-field__error" role="alert">
                {fieldErrors.expected_quantity_kg}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="supply-available-qty">
              Số lượng còn lại (kg)
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              id="supply-available-qty"
              name="available_quantity_kg"
              type="text"
              inputMode="decimal"
              className="farm-input"
              placeholder="Ví dụ: 120.250"
              value={values.available_quantity_kg}
              disabled={isDisabled}
              aria-invalid={fieldErrors.available_quantity_kg ? 'true' : undefined}
              aria-describedby={
                fieldErrors.available_quantity_kg ? 'supply-available-qty-error' : undefined
              }
              onChange={(event) => handleFieldChange('available_quantity_kg', event.target.value)}
            />
            {fieldErrors.available_quantity_kg ? (
              <p id="supply-available-qty-error" className="farm-field__error" role="alert">
                {fieldErrors.available_quantity_kg}
              </p>
            ) : null}
          </div>

          <div className="farm-field farm-form-grid__full">
            <label className="farm-field__label" htmlFor="supply-reference-price">
              Giá tham khảo (VNĐ/kg)
            </label>
            <input
              id="supply-reference-price"
              name="reference_price"
              type="text"
              inputMode="numeric"
              className="farm-input"
              placeholder="Để trống nếu thỏa thuận trực tiếp, VD: 1450000"
              value={values.reference_price}
              disabled={isDisabled}
              aria-invalid={fieldErrors.reference_price ? 'true' : undefined}
              aria-describedby={
                fieldErrors.reference_price
                  ? 'supply-price-hint supply-price-error'
                  : 'supply-price-hint'
              }
              onChange={(event) => handleFieldChange('reference_price', event.target.value)}
            />
            <p id="supply-price-hint" className="supply-price-hint">
              {REFERENCE_PRICE_DISCLAIMER}
            </p>
            {fieldErrors.reference_price ? (
              <p id="supply-price-error" className="farm-field__error" role="alert">
                {fieldErrors.reference_price}
              </p>
            ) : null}
          </div>

          <div className="farm-field farm-form-grid__full">
            <div className="farm-field__label-row">
              <label className="farm-field__label" htmlFor="supply-description">
                Mô tả chi tiết nguồn cung
              </label>
              <span className="farm-field__counter">
                {values.description.length}/{SUPPLY_LIMITS.DESCRIPTION_MAX}
              </span>
            </div>
            <textarea
              id="supply-description"
              name="description"
              rows={4}
              className="farm-input"
              placeholder="Mô tả tình trạng tôm, điều kiện giao nhận hoặc lưu ý cho thương lái (không bắt buộc)..."
              value={values.description}
              disabled={isDisabled}
              aria-invalid={fieldErrors.description ? 'true' : undefined}
              aria-describedby={fieldErrors.description ? 'supply-description-error' : undefined}
              onChange={(event) => handleFieldChange('description', event.target.value)}
            />
            {fieldErrors.description ? (
              <p id="supply-description-error" className="farm-field__error" role="alert">
                {fieldErrors.description}
              </p>
            ) : null}
          </div>
        </div>

        {!isReadOnly ? (
          <div className="farm-actions">
            <button
              type="submit"
              className="farm-btn farm-btn--primary"
              disabled={isSubmitting || (mode === 'edit' && !isDirty)}
            >
              {isSubmitting
                ? 'Đang lưu...'
                : mode === 'create'
                  ? 'Lưu tin nháp'
                  : 'Lưu thay đổi'}
            </button>
          </div>
        ) : null}
      </form>
    </section>
  )
}

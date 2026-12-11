import { useEffect, useRef, useState } from 'react'
import { AlertCircle, Lock, X } from 'lucide-react'
import {
  LOCATION_PRIVACY_META,
  RAFT_LIMITS,
  buildRaftFormValues,
  mapServerFieldErrors,
  validateRaftForm,
} from '../constants/farmConstants'
import { useDialogFocusTrap } from '../hooks/useDialogFocusTrap'
import { StatusBadge } from './StatusBadge'

const RAFT_FIELDS = ['code', 'name', 'area_id', 'latitude', 'longitude', 'note']
const FIRST_INVALID_SELECTOR =
  'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]'

/**
 * Modal Thêm / Sửa bè nuôi kèm badge khóa cứng area_only và cặp tọa độ riêng tư.
 * @param {{ isOpen: boolean, raft?: Record<string, unknown> | null, areas: Array<{ id: number, name: string }>, onClose: () => void, onSubmit: (payload: Record<string, unknown>) => Promise<void> }} props
 */
export function RaftFormModal({ isOpen, raft = null, areas, onClose, onSubmit }) {
  const isEdit = Boolean(raft)
  const [values, setValues] = useState(() => buildRaftFormValues(raft))
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [focusRequestId, setFocusRequestId] = useState(0)
  const formRef = useRef(null)
  const modalRef = useRef(null)
  const codeInputRef = useRef(null)

  useEffect(() => {
    if (!isOpen) {
      return
    }

    setValues(buildRaftFormValues(raft))
    setFieldErrors({})
    setSubmitError('')
  }, [isOpen, raft])

  useDialogFocusTrap({
    isOpen,
    containerRef: modalRef,
    initialFocusRef: codeInputRef,
    canClose: !isSubmitting,
    onClose,
  })

  useEffect(() => {
    if (focusRequestId > 0) {
      formRef.current?.querySelector(FIRST_INVALID_SELECTOR)?.focus()
    }
  }, [focusRequestId])

  if (!isOpen) {
    return null
  }

  const updateField = (field, nextValue) => {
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
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const validation = validateRaftForm(values, areas)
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
      await onSubmit(validation.payload)
    } catch (error) {
      if (error && error.status === 422) {
        setFieldErrors(mapServerFieldErrors(error.errors, RAFT_FIELDS))
        setFocusRequestId((id) => id + 1)
      }
      setSubmitError(error?.message || 'Không thể lưu thông tin bè nuôi.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div
      className="farm-modal-backdrop"
      role="presentation"
      onClick={(event) => {
        if (event.target === event.currentTarget && !isSubmitting) {
          onClose()
        }
      }}
    >
      <div
        ref={modalRef}
        className="farm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="raft-form-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="raft-form-modal-title" className="farm-card__heading">
            {isEdit ? 'Cập nhật thông tin bè nuôi' : 'Thêm bè nuôi mới'}
          </h2>
          <button
            type="button"
            className="farm-icon-btn"
            aria-label="Đóng hộp thoại"
            disabled={isSubmitting}
            onClick={onClose}
          >
            <X size={20} aria-hidden="true" focusable="false" />
          </button>
        </div>

        <form ref={formRef} className="farm-stack" noValidate onSubmit={handleSubmit}>
          {submitError ? (
            <div className="farm-notice farm-notice--danger" role="alert">
              <AlertCircle className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
              <span>{submitError}</span>
            </div>
          ) : null}

          <div className="farm-form-grid farm-form-grid--two">
            <div className="farm-field">
              <label className="farm-field__label" htmlFor="raft-code">
                Mã bè
                <span className="farm-field__required" aria-hidden="true">*</span>
              </label>
              <input
                ref={codeInputRef}
                id="raft-code"
                name="code"
                type="text"
                className="farm-input"
                placeholder="VD: BE-01"
                value={values.code}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.code ? 'true' : undefined}
                aria-describedby={fieldErrors.code ? 'raft-code-hint raft-code-error' : 'raft-code-hint'}
                onChange={(event) => updateField('code', event.target.value)}
              />
              <p className="farm-field__hint" id="raft-code-hint">
                1–30 ký tự: chữ không dấu, số và&nbsp;-,&nbsp;_,&nbsp;/.
              </p>
              {fieldErrors.code ? (
                <p className="farm-field__error" id="raft-code-error">
                  {fieldErrors.code}
                </p>
              ) : null}
            </div>

            <div className="farm-field">
              <label className="farm-field__label" htmlFor="raft-area-id">
                Khu vực nuôi
                <span className="farm-field__required" aria-hidden="true">*</span>
              </label>
              <select
                id="raft-area-id"
                name="area_id"
                className="farm-input"
                value={values.area_id}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.area_id ? 'true' : undefined}
                aria-describedby={fieldErrors.area_id ? 'raft-area-error' : undefined}
                onChange={(event) => updateField('area_id', event.target.value)}
              >
                <option value="">Chọn phường / xã Sông Cầu</option>
                {areas.map((area) => (
                  <option key={area.id} value={String(area.id)}>
                    {area.name}
                  </option>
                ))}
              </select>
              {fieldErrors.area_id ? (
                <p className="farm-field__error" id="raft-area-error">
                  {fieldErrors.area_id}
                </p>
              ) : null}
            </div>

            <div className="farm-field farm-form-grid__full">
              <label className="farm-field__label" htmlFor="raft-name">
                Tên bè
              </label>
              <input
                id="raft-name"
                name="name"
                type="text"
                className="farm-input"
                placeholder="VD: Cụm bè số 1 - Vịnh Xuân Đài"
                value={values.name}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.name ? 'true' : undefined}
                aria-describedby={fieldErrors.name ? 'raft-name-error' : undefined}
                onChange={(event) => updateField('name', event.target.value)}
              />
              {fieldErrors.name ? (
                <p className="farm-field__error" id="raft-name-error">
                  {fieldErrors.name}
                </p>
              ) : null}
            </div>
          </div>

          <div className="farm-privacy-box">
            <div className="farm-privacy-box__row">
              <span className="farm-field__label">Chế độ hiển thị vị trí</span>
              <StatusBadge
                label={LOCATION_PRIVACY_META.label}
                tone={LOCATION_PRIVACY_META.tone}
                icon={LOCATION_PRIVACY_META.icon}
              />
            </div>

            <div className="farm-notice farm-notice--mint">
              <Lock className="farm-notice__icon" size={18} aria-hidden="true" focusable="false" />
              <span>
                Tọa độ chính xác luôn riêng tư, không công khai. Bạn có thể để trống hoặc nhập đủ cả
                Vĩ độ và Kinh độ để tự quản lý.
              </span>
            </div>

            <div className="farm-form-grid farm-form-grid--two">
              <div className="farm-field">
                <label className="farm-field__label" htmlFor="raft-latitude">
                  Vĩ độ
                </label>
                <input
                  id="raft-latitude"
                  name="latitude"
                  type="text"
                  inputMode="decimal"
                  className="farm-input"
                  placeholder="VD: 13.45123"
                  value={values.latitude}
                  disabled={isSubmitting}
                  aria-invalid={fieldErrors.latitude ? 'true' : undefined}
                  aria-describedby={fieldErrors.latitude ? 'raft-latitude-error' : undefined}
                  onChange={(event) => updateField('latitude', event.target.value)}
                />
                {fieldErrors.latitude ? (
                  <p className="farm-field__error" id="raft-latitude-error">
                    {fieldErrors.latitude}
                  </p>
                ) : null}
              </div>

              <div className="farm-field">
                <label className="farm-field__label" htmlFor="raft-longitude">
                  Kinh độ
                </label>
                <input
                  id="raft-longitude"
                  name="longitude"
                  type="text"
                  inputMode="decimal"
                  className="farm-input"
                  placeholder="VD: 109.22345"
                  value={values.longitude}
                  disabled={isSubmitting}
                  aria-invalid={fieldErrors.longitude ? 'true' : undefined}
                  aria-describedby={fieldErrors.longitude ? 'raft-longitude-error' : undefined}
                  onChange={(event) => updateField('longitude', event.target.value)}
                />
                {fieldErrors.longitude ? (
                  <p className="farm-field__error" id="raft-longitude-error">
                    {fieldErrors.longitude}
                  </p>
                ) : null}
              </div>
            </div>
          </div>

          <div className="farm-field">
            <div className="farm-field__label-row">
              <label className="farm-field__label" htmlFor="raft-note">
                Ghi chú
              </label>
              <span className="farm-field__counter">
                {values.note.length}/{RAFT_LIMITS.NOTE_MAX}
              </span>
            </div>
            <textarea
              id="raft-note"
              name="note"
              rows={3}
              className="farm-input"
              placeholder="Ghi chú nội bộ về số lồng, độ sâu hoặc lịch chăm sóc (không bắt buộc)..."
              value={values.note}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.note ? 'true' : undefined}
              aria-describedby={fieldErrors.note ? 'raft-note-error' : undefined}
              onChange={(event) => updateField('note', event.target.value)}
            />
            {fieldErrors.note ? (
              <p className="farm-field__error" id="raft-note-error">
                {fieldErrors.note}
              </p>
            ) : null}
          </div>

          <div className="farm-actions">
            <button
              type="button"
              className="farm-btn farm-btn--secondary"
              disabled={isSubmitting}
              onClick={onClose}
            >
              Hủy
            </button>
            <button type="submit" className="farm-btn farm-btn--primary" disabled={isSubmitting}>
              {isSubmitting ? 'Đang lưu...' : isEdit ? 'Lưu thay đổi' : 'Thêm bè nuôi'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

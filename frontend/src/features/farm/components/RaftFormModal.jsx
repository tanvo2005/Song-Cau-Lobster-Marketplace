import { useEffect, useRef } from 'react'
import { AlertCircle, X } from 'lucide-react'
import { RAFT_LIMITS } from '../constants/farmConstants'
import { useDialogFocusTrap } from '../hooks/useDialogFocusTrap'
import { useRaftFormState } from '../hooks/useRaftFormState'
import { RaftLocationPicker } from './RaftLocationPicker'

const FIRST_INVALID_SELECTOR =
  'input[aria-invalid="true"], select[aria-invalid="true"], textarea[aria-invalid="true"]'

/**
 * Modal Thêm / Sửa bè nuôi kèm badge khóa cứng area_only, tự định vị và chọn vị trí trên bản đồ.
 */
export function RaftFormModal({ isOpen, raft = null, areas, onClose, onSubmit }) {
  const isEdit = Boolean(raft)
  const formRef = useRef(null)
  const modalRef = useRef(null)
  const codeInputRef = useRef(null)

  const {
    values,
    fieldErrors,
    submitError,
    isSubmitting,
    focusRequestId,
    updateField,
    updateCoordinatesPair,
    handleSubmit,
  } = useRaftFormState({ isOpen, raft, areas, onSubmit })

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

  if (!isOpen) return null

  return (
    <div
      className="farm-modal-backdrop"
      role="presentation"
      onClick={(e) => {
        if (e.target === e.currentTarget && !isSubmitting) onClose()
      }}
    >
      <div
        ref={modalRef}
        className="farm-modal farm-modal--raft"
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
                Mã bè<span className="farm-field__required" aria-hidden="true">*</span>
              </label>
              <input
                ref={codeInputRef} id="raft-code" name="code" type="text" className="farm-input"
                placeholder="VD: BE-01" value={values.code} disabled={isSubmitting}
                aria-invalid={fieldErrors.code ? 'true' : undefined}
                aria-describedby={fieldErrors.code ? 'raft-code-hint raft-code-error' : 'raft-code-hint'}
                onChange={(e) => updateField('code', e.target.value)}
              />
              <p className="farm-field__hint" id="raft-code-hint">
                1–30 ký tự: chữ không dấu, số và&nbsp;-,&nbsp;_,&nbsp;/.
              </p>
              {fieldErrors.code ? <p className="farm-field__error" id="raft-code-error">{fieldErrors.code}</p> : null}
            </div>

            <div className="farm-field">
              <label className="farm-field__label" htmlFor="raft-area-id">
                Khu vực nuôi<span className="farm-field__required" aria-hidden="true">*</span>
              </label>
              <select
                id="raft-area-id" name="area_id" className="farm-input" value={values.area_id} disabled={isSubmitting}
                aria-invalid={fieldErrors.area_id ? 'true' : undefined}
                aria-describedby={fieldErrors.area_id ? 'raft-area-error' : undefined}
                onChange={(e) => updateField('area_id', e.target.value)}
              >
                <option value="">Chọn phường / xã Sông Cầu</option>
                {areas.map((area) => <option key={area.id} value={String(area.id)}>{area.name}</option>)}
              </select>
              {fieldErrors.area_id ? <p className="farm-field__error" id="raft-area-error">{fieldErrors.area_id}</p> : null}
            </div>

            <div className="farm-field farm-form-grid__full">
              <label className="farm-field__label" htmlFor="raft-name">Tên bè</label>
              <input
                id="raft-name" name="name" type="text" className="farm-input"
                placeholder="VD: Cụm bè số 1 - Vịnh Xuân Đài" value={values.name} disabled={isSubmitting}
                aria-invalid={fieldErrors.name ? 'true' : undefined}
                aria-describedby={fieldErrors.name ? 'raft-name-error' : undefined}
                onChange={(e) => updateField('name', e.target.value)}
              />
              {fieldErrors.name ? <p className="farm-field__error" id="raft-name-error">{fieldErrors.name}</p> : null}
            </div>
          </div>

          <RaftLocationPicker
            key={raft?.id ?? 'new'}
            latitude={values.latitude}
            longitude={values.longitude}
            latitudeError={fieldErrors.latitude}
            longitudeError={fieldErrors.longitude}
            disabled={isSubmitting}
            onLatitudeChange={(value) => updateField('latitude', value)}
            onLongitudeChange={(value) => updateField('longitude', value)}
            onCoordinatesPairChange={updateCoordinatesPair}
          />

          <div className="farm-field">
            <div className="farm-field__label-row">
              <label className="farm-field__label" htmlFor="raft-note">Ghi chú</label>
              <span className="farm-field__counter">{values.note.length}/{RAFT_LIMITS.NOTE_MAX}</span>
            </div>
            <textarea
              id="raft-note" name="note" rows={3} className="farm-input"
              placeholder="Ghi chú nội bộ về số lồng, độ sâu hoặc lịch chăm sóc (không bắt buộc)..."
              value={values.note} disabled={isSubmitting}
              aria-invalid={fieldErrors.note ? 'true' : undefined}
              aria-describedby={fieldErrors.note ? 'raft-note-error' : undefined}
              onChange={(e) => updateField('note', e.target.value)}
            />
            {fieldErrors.note ? <p className="farm-field__error" id="raft-note-error">{fieldErrors.note}</p> : null}
          </div>

          <div className="farm-actions">
            <button type="button" className="farm-btn farm-btn--secondary" disabled={isSubmitting} onClick={onClose}>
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

import { useEffect, useMemo, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { AlertTriangle, CheckCircle2, X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityKg, parseDecimalToMilli, parseQuantityInput } from '../../../lib/quantityFormat'
import { formatReferencePriceVnd } from '../../supply/constants/supplyConstants'
import { createRfq } from '../api/rfqApi'
import {
  RFQ_LIMITS,
  RFQ_TRANSPARENCY_NOTICE,
  getTodayIsoLocal,
  validateCreateRfqForm,
} from '../constants/rfqConstants'
import '../rfq.css'
import '../../farm/farm.css'
import '../../admin/admin.css'

const FIELD_ORDER = ['requested_quantity_kg', 'target_unit_price', 'needed_by_date', 'note']

export function CreateRfqModal({ isOpen, listing, onClose }) {
  const [values, setValues] = useState({
    requested_quantity_kg: '',
    target_unit_price: '',
    needed_by_date: '',
    note: '',
  })
  const [errors, setErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [createdRfq, setCreatedRfq] = useState(null)
  const [pendingFocusField, setPendingFocusField] = useState(null)

  const modalRef = useRef(null)
  const qtyRef = useRef(null)
  const priceRef = useRef(null)
  const dateRef = useRef(null)
  const noteRef = useRef(null)

  const fieldRefs = useMemo(
    () => ({
      requested_quantity_kg: qtyRef,
      target_unit_price: priceRef,
      needed_by_date: dateRef,
      note: noteRef,
    }),
    [],
  )

  useEffect(() => {
    if (pendingFocusField && !isSubmitting) {
      fieldRefs[pendingFocusField]?.current?.focus()
      setPendingFocusField(null)
    }
  }, [pendingFocusField, isSubmitting, fieldRefs])

  useEffect(() => {
    if (isOpen) {
      setValues({
        requested_quantity_kg: '',
        target_unit_price: '',
        needed_by_date: '',
        note: '',
      })
      setErrors({})
      setSubmitError('')
      setIsSubmitting(false)
      setCreatedRfq(null)
    }
  }, [isOpen, listing?.id])

  useDialogFocusTrap({
    isOpen,
    containerRef: modalRef,
    initialFocusRef: qtyRef,
    onClose,
  })

  if (!isOpen || !listing) {
    return null
  }

  const parsedRequested = parseQuantityInput(values.requested_quantity_kg)
  const requestedMilli = parsedRequested.ok ? parsedRequested.milli : null
  const availableMilli = parseDecimalToMilli(String(listing.available_quantity_kg ?? ''))
  const isOverStock =
    requestedMilli !== null && availableMilli !== null && requestedMilli > availableMilli

  const focusFirstError = (errorMap, defer = false) => {
    for (const key of FIELD_ORDER) {
      if (errorMap[key]) {
        if (defer) {
          setPendingFocusField(key)
        } else {
          fieldRefs[key]?.current?.focus()
        }
        return
      }
    }
  }

  const handleChange = (field) => (event) => {
    const nextValue = event.target.value
    setValues((prev) => ({ ...prev, [field]: nextValue }))
    setErrors((prev) => {
      if (!prev[field]) {
        return prev
      }
      const next = { ...prev }
      delete next[field]
      return next
    })
    setSubmitError('')
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    const clientErrors = validateCreateRfqForm(values)
    if (Object.keys(clientErrors).length > 0) {
      setErrors(clientErrors)
      focusFirstError(clientErrors)
      return
    }

    const parsedSubmitQty = parseQuantityInput(values.requested_quantity_kg)
    const payload = {
      listing_id: listing.id,
      requested_quantity_kg: parsedSubmitQty.ok ? parsedSubmitQty.canonical : values.requested_quantity_kg.trim(),
    }

    if (listing.size_grade?.id) {
      payload.size_grade_id = listing.size_grade.id
    }
    if (values.target_unit_price.trim()) {
      payload.target_unit_price = Number(values.target_unit_price.trim())
    }
    if (values.needed_by_date.trim()) {
      payload.needed_by_date = values.needed_by_date.trim()
    }
    if (values.note.trim()) {
      payload.note = values.note.trim()
    }

    setIsSubmitting(true)
    setSubmitError('')
    setErrors({})

    try {
      const response = await createRfq(payload)
      setCreatedRfq(response?.data || { code: 'RFQ', id: null })
    } catch (err) {
      if (err?.status === 422 && err?.errors) {
        const mapped = {}
        Object.entries(err.errors).forEach(([key, msgs]) => {
          if (Array.isArray(msgs) && msgs.length > 0) {
            mapped[key] = msgs[0]
          }
        })
        setErrors(mapped)
        setSubmitError(err?.message || 'Vui lòng kiểm tra lại thông tin yêu cầu báo giá.')
        focusFirstError(mapped, true)
      } else {
        setSubmitError(err?.message || 'Không thể gửi yêu cầu báo giá lúc này.')
      }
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
        aria-labelledby="create-rfq-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="create-rfq-modal-title" className="farm-card__title">
            Gửi yêu cầu báo giá (RFQ)
          </h2>
          <button
            type="button"
            className="farm-icon-btn"
            aria-label="Đóng biểu mẫu yêu cầu báo giá"
            onClick={onClose}
            disabled={isSubmitting}
          >
            <X size={20} aria-hidden="true" focusable="false" />
          </button>
        </div>

        <div className="rfq-summary-box">
          <strong>{listing.title}</strong>
          <p className="farm-muted">
            {listing.species?.name || 'Tôm hùm'}
            {listing.size_grade?.name ? ` · ${listing.size_grade.name}` : ''}
            {listing.area?.name ? ` · ${listing.area.name}` : ''}
          </p>
          <p className="farm-muted">
            Còn lại: <strong>{formatQuantityKg(listing.available_quantity_kg)}</strong> · Giá tham khảo:{' '}
            <span className="rfq-price">{formatReferencePriceVnd(listing.reference_price)}</span>
          </p>
        </div>

        {createdRfq ? (
          <div className="farm-stack" role="status" aria-live="polite">
            <div className="farm-alert--success">
              <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
              <span>
                Đã gửi yêu cầu báo giá <strong>{createdRfq.code}</strong> tới hộ nuôi thành công.
              </span>
            </div>
            <p className="farm-muted">
              Hộ nuôi sẽ xem xét và phản hồi báo giá trong thời hạn hiệu lực. Bạn có thể theo dõi trong mục Yêu cầu báo giá của tôi.
            </p>
            <div className="farm-modal__actions">
              <button type="button" className="farm-btn farm-btn--secondary" onClick={onClose}>
                Đóng
              </button>
              <Link
                className="farm-btn farm-btn--primary"
                to={createdRfq.id ? `/thuong-lai/rfq/${createdRfq.id}` : '/thuong-lai/rfq'}
              >
                {createdRfq.id ? 'Xem chi tiết RFQ vừa tạo' : 'Xem danh sách RFQ của tôi'}
              </Link>
            </div>
          </div>
        ) : (
          <form className="farm-stack" onSubmit={handleSubmit} noValidate>
            {submitError ? (
              <div className="farm-alert farm-alert--error" role="alert">
                {submitError}
              </div>
            ) : null}

            <div className="farm-field">
              <label htmlFor="rfq-quantity" className="farm-field__label">
                Số lượng cần mua (kg) <span aria-hidden="true">*</span>
              </label>
              <input
                ref={qtyRef}
                id="rfq-quantity"
                type="text"
                inputMode="decimal"
                className="farm-input"
                placeholder="Ví dụ: 50 hoặc 50.25"
                value={values.requested_quantity_kg}
                onChange={handleChange('requested_quantity_kg')}
                aria-invalid={Boolean(errors.requested_quantity_kg)}
                aria-describedby="rfq-quantity-hint"
                disabled={isSubmitting}
              />
              <span id="rfq-quantity-hint" className="farm-muted">
                Tối đa 3 chữ số thập phân. Không trừ tồn kho ngay khi gửi RFQ.
              </span>
              {errors.requested_quantity_kg ? (
                <p className="farm-error-text" role="alert">
                  {errors.requested_quantity_kg}
                </p>
              ) : null}
              {isOverStock ? (
                <div className="rfq-warning-box" role="status">
                  <AlertTriangle size={18} aria-hidden="true" focusable="false" />
                  <span>
                    Số lượng bạn nhập vượt lượng còn lại của tin đăng ({formatQuantityKg(listing.available_quantity_kg)}). Bạn vẫn có thể gửi để hộ nuôi xem xét và báo giá phù hợp.
                  </span>
                </div>
              ) : null}
            </div>

            <div className="farm-field">
              <label htmlFor="rfq-target-price" className="farm-field__label">
                Đơn giá mong muốn (VNĐ/kg, tùy chọn)
              </label>
              <input
                ref={priceRef}
                id="rfq-target-price"
                type="text"
                inputMode="numeric"
                className="farm-input"
                placeholder="Ví dụ: 1450000"
                value={values.target_unit_price}
                onChange={handleChange('target_unit_price')}
                aria-invalid={Boolean(errors.target_unit_price)}
                disabled={isSubmitting}
              />
              {errors.target_unit_price ? (
                <p className="farm-error-text" role="alert">
                  {errors.target_unit_price}
                </p>
              ) : null}
            </div>

            <div className="farm-field">
              <label htmlFor="rfq-needed-date" className="farm-field__label">
                Ngày dự kiến cần hàng (tùy chọn)
              </label>
              <input
                ref={dateRef}
                id="rfq-needed-date"
                type="date"
                min={getTodayIsoLocal()}
                className="farm-input"
                value={values.needed_by_date}
                onChange={handleChange('needed_by_date')}
                aria-invalid={Boolean(errors.needed_by_date)}
                disabled={isSubmitting}
              />
              {errors.needed_by_date ? (
                <p className="farm-error-text" role="alert">
                  {errors.needed_by_date}
                </p>
              ) : null}
            </div>

            <div className="farm-field">
              <label htmlFor="rfq-note" className="farm-field__label">
                Yêu cầu / Ghi chú thêm (tùy chọn, tối đa {RFQ_LIMITS.NOTE_MAX} ký tự)
              </label>
              <textarea
                ref={noteRef}
                id="rfq-note"
                rows={3}
                maxLength={RFQ_LIMITS.NOTE_MAX}
                className="farm-textarea"
                placeholder="Ghi rõ yêu cầu quy cách, địa điểm giao nhận dự kiến, đóng thùng oxy..."
                value={values.note}
                onChange={handleChange('note')}
                aria-invalid={Boolean(errors.note)}
                aria-describedby="rfq-note-transparency"
                disabled={isSubmitting}
              />
              <p id="rfq-note-transparency" className="rfq-transparency-note">
                {RFQ_TRANSPARENCY_NOTICE}
              </p>
              {errors.note ? (
                <p className="farm-error-text" role="alert">
                  {errors.note}
                </p>
              ) : null}
            </div>

            <div className="farm-modal__actions">
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={onClose}
                disabled={isSubmitting}
              >
                Hủy
              </button>
              <button type="submit" className="farm-btn farm-btn--primary" disabled={isSubmitting}>
                {isSubmitting ? 'Đang gửi yêu cầu...' : 'Gửi yêu cầu báo giá'}
              </button>
            </div>
          </form>
        )}
      </div>
    </div>
  )
}

import { useEffect, useMemo, useRef, useState } from 'react'
import { X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityForInput, formatQuantityKg, parseQuantityInput } from '../../../lib/quantityFormat'
import { counterQuotation, submitInitialQuotation } from '../api/rfqApi'
import {
  RFQ_LIMITS,
  RFQ_TRANSPARENCY_NOTICE,
  calculateEstimatedVnd,
  formatVnd,
  getTodayIsoLocal,
  validateQuotationForm,
} from '../constants/rfqConstants'
import '../rfq.css'
import '../../farm/farm.css'
import '../../admin/admin.css'

const FIELD_ORDER = [
  'unit_price',
  'quantity_kg',
  'delivery_terms',
  'payment_terms',
  'delivery_date',
  'note',
]

/**
 * Modal dùng chung cho Hộ nuôi gửi báo giá đầu V1 (mode='initial')
 * và hai bên gửi đề xuất điều chỉnh (mode='counter').
 */
export function QuotationFormModal({
  isOpen,
  mode = 'initial',
  rfq,
  targetQuotation = null,
  onClose,
  onSuccess,
}) {
  const [values, setValues] = useState({
    unit_price: '',
    quantity_kg: '',
    delivery_terms: '',
    payment_terms: '',
    delivery_date: '',
    note: '',
  })
  const [errors, setErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [pendingFocusField, setPendingFocusField] = useState(null)

  const modalRef = useRef(null)
  const priceRef = useRef(null)
  const qtyRef = useRef(null)
  const deliveryTermsRef = useRef(null)
  const paymentTermsRef = useRef(null)
  const deliveryDateRef = useRef(null)
  const noteRef = useRef(null)

  const fieldRefs = useMemo(
    () => ({
      unit_price: priceRef,
      quantity_kg: qtyRef,
      delivery_terms: deliveryTermsRef,
      payment_terms: paymentTermsRef,
      delivery_date: deliveryDateRef,
      note: noteRef,
    }),
    [],
  )

  useEffect(() => {
    if (!isOpen || !rfq) {
      return
    }
    if (mode === 'counter' && targetQuotation) {
      setValues({
        unit_price: String(targetQuotation.unit_price ?? ''),
        quantity_kg: formatQuantityForInput(targetQuotation.quantity_kg),
        delivery_terms: targetQuotation.delivery_terms ?? '',
        payment_terms: targetQuotation.payment_terms ?? '',
        delivery_date: targetQuotation.delivery_date ?? '',
        note: '',
      })
    } else {
      setValues({
        unit_price: '',
        quantity_kg: formatQuantityForInput(rfq.requested_quantity_kg),
        delivery_terms: '',
        payment_terms: '',
        delivery_date: rfq.needed_by_date ?? '',
        note: '',
      })
    }
    setErrors({})
    setSubmitError('')
    setIsSubmitting(false)
    setPendingFocusField(null)
  }, [isOpen, mode, rfq, targetQuotation])

  useEffect(() => {
    if (pendingFocusField && !isSubmitting) {
      fieldRefs[pendingFocusField]?.current?.focus()
      setPendingFocusField(null)
    }
  }, [pendingFocusField, isSubmitting, fieldRefs])

  useDialogFocusTrap({
    isOpen,
    containerRef: modalRef,
    initialFocusRef: priceRef,
    onClose,
  })

  if (!isOpen || !rfq) {
    return null
  }

  const maxAvailableKg = rfq.listing?.available_quantity_kg ?? null
  const parsedQtyPreview = parseQuantityInput(values.quantity_kg)
  const estimatedTotal = parsedQtyPreview.ok
    ? calculateEstimatedVnd(parsedQtyPreview.canonical, values.unit_price)
    : null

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

    const clientErrors = validateQuotationForm(values, maxAvailableKg)
    if (Object.keys(clientErrors).length > 0) {
      setErrors(clientErrors)
      focusFirstError(clientErrors)
      return
    }

    const parsedSubmitQty = parseQuantityInput(values.quantity_kg)
    const payload = {
      unit_price: Number(values.unit_price.trim()),
      quantity_kg: parsedSubmitQty.ok ? parsedSubmitQty.canonical : values.quantity_kg.trim(),
      delivery_terms: values.delivery_terms.trim() || null,
      payment_terms: values.payment_terms.trim() || null,
      delivery_date: values.delivery_date.trim() || null,
      note: values.note.trim() || null,
    }

    setIsSubmitting(true)
    setSubmitError('')
    setErrors({})

    try {
      if (mode === 'counter' && targetQuotation) {
        await counterQuotation(targetQuotation.id, payload)
      } else {
        await submitInitialQuotation(rfq.id, payload)
      }
      onSuccess?.()
    } catch (err) {
      if (err?.status === 422 && err?.errors) {
        const mapped = {}
        Object.entries(err.errors).forEach(([key, msgs]) => {
          if (Array.isArray(msgs) && msgs.length > 0) {
            mapped[key] = msgs[0]
          }
        })
        setErrors(mapped)
        setSubmitError(err?.message || 'Vui lòng kiểm tra lại thông tin đề xuất.')
        focusFirstError(mapped, true)
      } else {
        setSubmitError(err?.message || 'Không thể gửi báo giá lúc này.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const modalTitle =
    mode === 'counter'
      ? `Đề xuất điều chỉnh (V${(targetQuotation?.version_no || 1) + 1})`
      : `Gửi báo giá đầu tiên — ${rfq.code}`

  const submitLabel =
    mode === 'counter'
      ? isSubmitting
        ? 'Đang gửi đề xuất...'
        : 'Gửi đề xuất điều chỉnh'
      : isSubmitting
        ? 'Đang gửi báo giá...'
        : 'Gửi báo giá'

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
        aria-labelledby="quotation-form-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="quotation-form-modal-title" className="farm-card__title">
            {modalTitle}
          </h2>
          <button
            type="button"
            className="farm-icon-btn"
            aria-label="Đóng biểu mẫu báo giá"
            onClick={onClose}
            disabled={isSubmitting}
          >
            <X size={20} aria-hidden="true" focusable="false" />
          </button>
        </div>

        <div className="rfq-summary-box">
          <strong>
            {rfq.code} · {rfq.listing?.title || rfq.species?.name || 'Nguồn cung'}
          </strong>
          <p className="farm-muted">
            Khách yêu cầu: <strong>{formatQuantityKg(rfq.requested_quantity_kg)}</strong>
            {rfq.target_unit_price ? ` · Giá mong muốn: ${formatVnd(rfq.target_unit_price)}/kg` : ''}
            {maxAvailableKg ? ` · Lượng còn lại: ${formatQuantityKg(maxAvailableKg)}` : ''}
          </p>
          <p className="farm-muted">
            Hiệu lực báo giá: <strong>3 ngày kể từ lúc gửi</strong> (do hệ thống tự động thiết lập).
          </p>
        </div>

        <form className="farm-stack" onSubmit={handleSubmit} noValidate>
          {submitError ? (
            <div className="farm-alert farm-alert--error" role="alert">
              {submitError}
            </div>
          ) : null}

          <div className="farm-field">
            <label htmlFor="quote-unit-price" className="farm-field__label">
              Đơn giá đề xuất (VNĐ/kg) <span aria-hidden="true">*</span>
            </label>
            <input
              ref={priceRef}
              id="quote-unit-price"
              type="text"
              inputMode="numeric"
              className="farm-input"
              placeholder="Ví dụ: 1500000"
              value={values.unit_price}
              onChange={handleChange('unit_price')}
              aria-invalid={Boolean(errors.unit_price)}
              disabled={isSubmitting}
            />
            {errors.unit_price ? (
              <p className="farm-error-text" role="alert">
                {errors.unit_price}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label htmlFor="quote-quantity" className="farm-field__label">
              Số lượng có thể cung cấp (kg) <span aria-hidden="true">*</span>
            </label>
            <input
              ref={qtyRef}
              id="quote-quantity"
              type="text"
              inputMode="decimal"
              className="farm-input"
              placeholder="Ví dụ: 35.5"
              value={values.quantity_kg}
              onChange={handleChange('quantity_kg')}
              aria-invalid={Boolean(errors.quantity_kg)}
              disabled={isSubmitting}
            />
            {errors.quantity_kg ? (
              <p className="farm-error-text" role="alert">
                {errors.quantity_kg}
              </p>
            ) : null}
          </div>

          <div className="rfq-estimate-box" aria-live="polite">
            <span className="farm-field__label">Tổng giá trị tạm tính</span>
            <span className="rfq-estimate-box__amount">
              {estimatedTotal ? formatVnd(estimatedTotal) : 'Nhập đơn giá và số lượng'}
            </span>
            <span className="farm-muted">
              Giá trị cuối cùng sẽ tính theo khối lượng cân thực tế khi giao nhận.
            </span>
          </div>

          <div className="farm-field">
            <label htmlFor="quote-delivery-terms" className="farm-field__label">
              Điều kiện giao nhận (tùy chọn)
            </label>
            <input
              ref={deliveryTermsRef}
              id="quote-delivery-terms"
              type="text"
              maxLength={RFQ_LIMITS.TERMS_MAX}
              className="farm-input"
              placeholder="Ví dụ: Giao sống tại bến Xuân Đài, đóng thùng oxy"
              value={values.delivery_terms}
              onChange={handleChange('delivery_terms')}
              aria-invalid={Boolean(errors.delivery_terms)}
              disabled={isSubmitting}
            />
            {errors.delivery_terms ? (
              <p className="farm-error-text" role="alert">
                {errors.delivery_terms}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label htmlFor="quote-payment-terms" className="farm-field__label">
              Điều kiện thanh toán ngoại tuyến (tùy chọn)
            </label>
            <input
              ref={paymentTermsRef}
              id="quote-payment-terms"
              type="text"
              maxLength={RFQ_LIMITS.TERMS_MAX}
              className="farm-input"
              placeholder="Ví dụ: Tiền mặt hoặc chuyển khoản trực tiếp sau khi cân thực tế"
              value={values.payment_terms}
              onChange={handleChange('payment_terms')}
              aria-invalid={Boolean(errors.payment_terms)}
              disabled={isSubmitting}
            />
            <span className="farm-muted">
              Mô tả phương thức thanh toán ngoại tuyến giữa hai bên; nền tảng không thu hộ.
            </span>
            {errors.payment_terms ? (
              <p className="farm-error-text" role="alert">
                {errors.payment_terms}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label htmlFor="quote-delivery-date" className="farm-field__label">
              Ngày giao dự kiến (tùy chọn)
            </label>
            <input
              ref={deliveryDateRef}
              id="quote-delivery-date"
              type="date"
              min={getTodayIsoLocal()}
              className="farm-input"
              value={values.delivery_date}
              onChange={handleChange('delivery_date')}
              aria-invalid={Boolean(errors.delivery_date)}
              disabled={isSubmitting}
            />
            {errors.delivery_date ? (
              <p className="farm-error-text" role="alert">
                {errors.delivery_date}
              </p>
            ) : null}
          </div>

          <div className="farm-field">
            <label htmlFor="quote-note" className="farm-field__label">
              Ghi chú thêm (tùy chọn, tối đa {RFQ_LIMITS.NOTE_MAX} ký tự)
            </label>
            <textarea
              ref={noteRef}
              id="quote-note"
              rows={3}
              maxLength={RFQ_LIMITS.NOTE_MAX}
              className="farm-textarea"
              placeholder="Thông tin bổ sung về chất lượng tôm, khung giờ cân giao..."
              value={values.note}
              onChange={handleChange('note')}
              aria-invalid={Boolean(errors.note)}
              aria-describedby="quote-note-transparency"
              disabled={isSubmitting}
            />
            <p id="quote-note-transparency" className="rfq-transparency-note">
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
              {submitLabel}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

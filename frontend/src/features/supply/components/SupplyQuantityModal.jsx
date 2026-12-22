import { useEffect, useRef, useState } from 'react'
import { AlertCircle, AlertTriangle, X } from 'lucide-react'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { mapServerFieldErrors } from '../../farm/constants/farmConstants'
import {
  formatQuantityForInput,
  parseDecimalToMilli,
  parseQuantityInput,
} from '../../../lib/quantityFormat'

const QTY_FIELDS = ['expected_quantity_kg', 'available_quantity_kg']

/**
 * Modal cập nhật nhanh số lượng (mode='quantity') hoặc mở bán lại (mode='reopen').
 * Xử lý chuỗi DECIMAL(12,3) chính xác bằng BigInt (không qua float).
 * @param {{ listing: Record<string, unknown> | null, mode: 'quantity' | 'reopen', isSubmitting: boolean, onClose: () => void, onSubmit: (payload: Record<string, string>) => Promise<void> }} props
 */
export function SupplyQuantityModal({ listing, mode, isSubmitting, onClose, onSubmit }) {
  const isOpen = Boolean(listing)
  const isReopen = mode === 'reopen'
  const [expectedQty, setExpectedQty] = useState('')
  const [availableQty, setAvailableQty] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const modalRef = useRef(null)
  const availInputRef = useRef(null)

  useEffect(() => {
    if (!listing) {
      return
    }
    setExpectedQty(formatQuantityForInput(listing.expected_quantity_kg))
    setAvailableQty(formatQuantityForInput(listing.available_quantity_kg))
    setFieldErrors({})
    setSubmitError('')
  }, [listing, mode])

  useDialogFocusTrap({
    isOpen,
    containerRef: modalRef,
    initialFocusRef: availInputRef,
    canClose: !isSubmitting,
    onClose,
  })

  if (!listing) {
    return null
  }

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }

    /** @type {Record<string, string>} */
    const errors = {}
    const expectedParsed = isReopen ? null : parseQuantityInput(expectedQty)
    const expectedMilli = isReopen
      ? parseDecimalToMilli(String(listing.expected_quantity_kg || ''))
      : expectedParsed?.ok
        ? expectedParsed.milli
        : null
    const availableParsed = parseQuantityInput(availableQty, { allowZero: !isReopen })

    if (!isReopen && !expectedParsed?.ok) {
      errors.expected_quantity_kg =
        expectedParsed?.reason === 'thousands_separator' || expectedParsed?.reason === 'too_many_decimals'
          ? expectedParsed.message
          : 'Số lượng dự kiến phải lớn hơn 0 (tối đa 3 chữ số thập phân).'
    }

    if (!availableParsed.ok) {
      if (availableParsed.reason === 'thousands_separator' || availableParsed.reason === 'too_many_decimals') {
        errors.available_quantity_kg = availableParsed.message
      } else if (isReopen && availableParsed.reason === 'non_positive') {
        errors.available_quantity_kg = 'Muốn mở bán lại, số lượng còn lại phải lớn hơn 0.'
      } else {
        errors.available_quantity_kg = 'Số lượng còn lại không hợp lệ (không âm, tối đa 3 chữ số thập phân).'
      }
    } else if (expectedMilli !== null && expectedMilli > 0n && availableParsed.milli > expectedMilli) {
      errors.available_quantity_kg = 'Số lượng còn lại không được lớn hơn số lượng dự kiến.'
    }

    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      setSubmitError('')
      return
    }

    /** @type {Record<string, string>} */
    const payload = {}
    if (isReopen) {
      payload.available_quantity_kg = availableParsed.canonical
    } else {
      const origExpectedMilli = parseDecimalToMilli(listing.expected_quantity_kg)
      const origAvailableMilli = parseDecimalToMilli(listing.available_quantity_kg)
      if (expectedParsed?.ok && expectedParsed.milli !== origExpectedMilli) {
        payload.expected_quantity_kg = expectedParsed.canonical
      }
      if (availableParsed.milli !== origAvailableMilli) {
        payload.available_quantity_kg = availableParsed.canonical
      }
      if (Object.keys(payload).length === 0) {
        setSubmitError('Vui lòng thay đổi ít nhất một trường số lượng trước khi lưu.')
        return
      }
    }

    setFieldErrors({})
    setSubmitError('')

    try {
      await onSubmit(payload)
    } catch (error) {
      if (error && error.status === 422) {
        setFieldErrors(mapServerFieldErrors(error.errors, QTY_FIELDS))
      }
      setSubmitError(error?.message || 'Không thể cập nhật số lượng tin đăng.')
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
        aria-labelledby="supply-qty-modal-title"
        tabIndex={-1}
      >
        <div className="farm-modal__header">
          <h2 id="supply-qty-modal-title" className="farm-card__heading">
            {isReopen ? 'Mở bán lại tin nguồn cung' : 'Cập nhật nhanh số lượng'}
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

        <p className="farm-copy">{String(listing.title || '')}</p>

        {!isReopen && listing.status === 'open' ? (
          <div className="farm-notice farm-notice--warning">
            <AlertTriangle
              className="farm-notice__icon"
              size={18}
              aria-hidden="true"
              focusable="false"
            />
            <span>
              Nếu cập nhật số lượng còn lại về <strong>0</strong>, tin đăng đang mở sẽ tự động
              chuyển sang trạng thái <strong>Tạm hết</strong>.
            </span>
          </div>
        ) : null}

        <form className="farm-stack" noValidate onSubmit={handleSubmit}>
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

          {!isReopen ? (
            <div className="farm-field">
              <label className="farm-field__label" htmlFor="modal-expected-qty">
                Số lượng dự kiến (kg)
                <span className="farm-field__required" aria-hidden="true">*</span>
              </label>
              <input
                id="modal-expected-qty"
                type="text"
                inputMode="decimal"
                className="farm-input"
                value={expectedQty}
                disabled={isSubmitting}
                aria-invalid={fieldErrors.expected_quantity_kg ? 'true' : undefined}
                aria-describedby={
                  fieldErrors.expected_quantity_kg ? 'modal-expected-qty-error' : undefined
                }
                onChange={(event) => {
                  setExpectedQty(event.target.value)
                  if (fieldErrors.expected_quantity_kg) {
                    setFieldErrors((prev) => ({ ...prev, expected_quantity_kg: '' }))
                  }
                }}
              />
              {fieldErrors.expected_quantity_kg ? (
                <p id="modal-expected-qty-error" className="farm-field__error" role="alert">
                  {fieldErrors.expected_quantity_kg}
                </p>
              ) : null}
            </div>
          ) : null}

          <div className="farm-field">
            <label className="farm-field__label" htmlFor="modal-available-qty">
              Số lượng còn lại (kg)
              <span className="farm-field__required" aria-hidden="true">*</span>
            </label>
            <input
              ref={availInputRef}
              id="modal-available-qty"
              type="text"
              inputMode="decimal"
              className="farm-input"
              value={availableQty}
              disabled={isSubmitting}
              aria-invalid={fieldErrors.available_quantity_kg ? 'true' : undefined}
              aria-describedby={
                fieldErrors.available_quantity_kg ? 'modal-available-qty-error' : undefined
              }
              onChange={(event) => {
                setAvailableQty(event.target.value)
                if (fieldErrors.available_quantity_kg) {
                  setFieldErrors((prev) => ({ ...prev, available_quantity_kg: '' }))
                }
              }}
            />
            {fieldErrors.available_quantity_kg ? (
              <p id="modal-available-qty-error" className="farm-field__error" role="alert">
                {fieldErrors.available_quantity_kg}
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
              {isSubmitting
                ? 'Đang xử lý...'
                : isReopen
                  ? 'Xác nhận mở bán lại'
                  : 'Lưu số lượng'}
            </button>
          </div>
        </form>
      </div>
    </div>
  )
}

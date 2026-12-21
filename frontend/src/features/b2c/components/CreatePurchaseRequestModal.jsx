import { useEffect, useRef, useState } from 'react'
import { Link } from 'react-router-dom'
import { CheckCircle2, X } from 'lucide-react'
import { useAuth } from '../../auth'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { createPurchaseRequest } from '../api/purchaseRequestApi'
import { parseQuantityInput } from '../../../lib/quantityFormat'
import { formatB2cVnd, VN_PHONE_REGEX } from '../constants/b2cConstants'
import '../../farm/farm.css'

export function CreatePurchaseRequestModal({ isOpen, listing, onClose }) {
  const { user } = useAuth()
  const [quantityKg, setQuantityKg] = useState('')
  const [contactName, setContactName] = useState('')
  const [contactPhone, setContactPhone] = useState('')
  const [note, setNote] = useState('')
  const [fieldErrors, setFieldErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [createdPr, setCreatedPr] = useState(null)

  const dialogRef = useRef(null)
  const qtyRef = useRef(null)
  const nameRef = useRef(null)
  const phoneRef = useRef(null)

  useEffect(() => {
    if (isOpen) {
      setQuantityKg('')
      setContactName(user?.full_name || '')
      setContactPhone(user?.phone || '')
      setNote('')
      setFieldErrors({})
      setSubmitError('')
      setCreatedPr(null)
      setIsSubmitting(false)
    }
  }, [isOpen, user?.full_name, user?.phone])

  useDialogFocusTrap({
    isOpen,
    containerRef: dialogRef,
    initialFocusRef: qtyRef,
    onClose,
  })

  if (!isOpen || !listing) {
    return null
  }

  function validate() {
    const errors = {}
    const parsedQty = parseQuantityInput(quantityKg)
    if (!parsedQty.ok) {
      errors.quantity_kg =
        parsedQty.reason === 'thousands_separator' || parsedQty.reason === 'too_many_decimals'
          ? parsedQty.message
          : 'Vui lòng nhập số lượng dự kiến mua lớn hơn 0 (tối đa 3 chữ số thập phân).'
    }
    const nameTrim = contactName.trim()
    if (nameTrim.length < 2 || nameTrim.length > 120) {
      errors.contact_name = 'Họ tên liên hệ cần từ 2 đến 120 ký tự.'
    }
    const phoneTrim = contactPhone.trim()
    if (!VN_PHONE_REGEX.test(phoneTrim)) {
      errors.contact_phone = 'Số điện thoại Việt Nam không hợp lệ (VD: 0905123456).'
    }
    return errors
  }

  async function handleSubmit(event) {
    event.preventDefault()
    if (isSubmitting) {
      return
    }
    const errors = validate()
    if (Object.keys(errors).length > 0) {
      setFieldErrors(errors)
      if (errors.quantity_kg) qtyRef.current?.focus()
      else if (errors.contact_name) nameRef.current?.focus()
      else if (errors.contact_phone) phoneRef.current?.focus()
      return
    }

    setFieldErrors({})
    setSubmitError('')
    setIsSubmitting(true)
    try {
      const parsedQty = parseQuantityInput(quantityKg)
      const response = await createPurchaseRequest({
        listing_id: listing.id,
        quantity_kg: parsedQty.ok ? parsedQty.canonical : quantityKg.trim(),
        contact_name: contactName.trim(),
        contact_phone: contactPhone.trim(),
        note: note.trim() || null,
      })
      setCreatedPr(response?.data ?? response)
    } catch (err) {
      if (err?.errors && typeof err.errors === 'object') {
        const mapped = {}
        for (const [k, v] of Object.entries(err.errors)) {
          mapped[k] = Array.isArray(v) ? v[0] : String(v)
        }
        setFieldErrors(mapped)
      }
      setSubmitError(err?.message || 'Không thể gửi yêu cầu mua hàng. Vui lòng thử lại.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div
      className="farm-modal-backdrop"
      role="presentation"
      onClick={(e) => {
        if (e.target === e.currentTarget && !isSubmitting) onClose()
      }}
    >
      <div
        ref={dialogRef}
        className="farm-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="b2c-pr-modal-title"
      >
        <div className="farm-modal__header">
          <h2 id="b2c-pr-modal-title" className="farm-card__title">
            Gửi yêu cầu mua hàng trực tiếp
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

        <div className="farm-modal__body">
          <div className="farm-info-box">
            <p className="farm-table__title">{listing.title}</p>
            <p className="farm-table__sub">
              {listing.species?.name || 'Tôm hùm'}
              {listing.size_grade?.name ? ` · ${listing.size_grade.name}` : ''}
              {listing.area?.name ? ` · ${listing.area.name}` : ''}
            </p>
            <p className="farm-table__sub">
              Giá tham khảo: <strong>{formatB2cVnd(listing.reference_price)}</strong>
            </p>
          </div>

          {createdPr ? (
            <div className="farm-stack" role="status" aria-live="polite">
              <div className="farm-alert--success">
                <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
                <span>
                  Đã gửi yêu cầu mua hàng mã <strong>{createdPr.code}</strong> tới hộ nuôi.
                </span>
              </div>
              <p className="farm-card__desc">
                Hộ nuôi sẽ xem thông tin liên hệ và phản hồi trực tiếp cho bạn. Nền tảng không thu tiền trực tuyến.
              </p>
              <div className="farm-modal__actions">
                <button type="button" className="farm-btn farm-btn--secondary" onClick={onClose}>
                  Đóng
                </button>
                <Link className="farm-btn farm-btn--primary" to="/khach-hang/yeu-cau-mua" onClick={onClose}>
                  Xem yêu cầu mua của tôi
                </Link>
              </div>
            </div>
          ) : (
            <form className="farm-form" onSubmit={handleSubmit} noValidate>
              {submitError ? (
                <p className="farm-error-text" role="alert">
                  {submitError}
                </p>
              ) : null}

              <div className="farm-field">
                <label className="farm-label" htmlFor="b2c-qty">
                  Số lượng dự kiến mua (kg) <span aria-hidden="true">*</span>
                </label>
                <input
                  ref={qtyRef}
                  id="b2c-qty"
                  type="text"
                  inputMode="decimal"
                  className="farm-input"
                  value={quantityKg}
                  onChange={(e) => setQuantityKg(e.target.value)}
                  placeholder="VD: 2.5"
                  disabled={isSubmitting}
                  aria-invalid={Boolean(fieldErrors.quantity_kg)}
                />
                {fieldErrors.quantity_kg ? (
                  <p className="farm-error-text">{fieldErrors.quantity_kg}</p>
                ) : null}
              </div>

              <div className="farm-field">
                <label className="farm-label" htmlFor="b2c-contact-name">
                  Họ tên liên hệ <span aria-hidden="true">*</span>
                </label>
                <input
                  ref={nameRef}
                  id="b2c-contact-name"
                  type="text"
                  autoComplete="name"
                  className="farm-input"
                  value={contactName}
                  onChange={(e) => setContactName(e.target.value)}
                  disabled={isSubmitting}
                  aria-invalid={Boolean(fieldErrors.contact_name)}
                />
                {fieldErrors.contact_name ? (
                  <p className="farm-error-text">{fieldErrors.contact_name}</p>
                ) : null}
              </div>

              <div className="farm-field">
                <label className="farm-label" htmlFor="b2c-contact-phone">
                  Số điện thoại liên hệ <span aria-hidden="true">*</span>
                </label>
                <input
                  ref={phoneRef}
                  id="b2c-contact-phone"
                  type="tel"
                  autoComplete="tel"
                  className="farm-input"
                  value={contactPhone}
                  onChange={(e) => setContactPhone(e.target.value)}
                  placeholder="0905123456"
                  disabled={isSubmitting}
                  aria-invalid={Boolean(fieldErrors.contact_phone)}
                />
                {fieldErrors.contact_phone ? (
                  <p className="farm-error-text">{fieldErrors.contact_phone}</p>
                ) : null}
              </div>

              <div className="farm-field">
                <label className="farm-label" htmlFor="b2c-note">
                  Ghi chú / Thời gian mong muốn (tùy chọn)
                </label>
                <textarea
                  id="b2c-note"
                  rows={3}
                  className="farm-textarea"
                  value={note}
                  onChange={(e) => setNote(e.target.value)}
                  placeholder="VD: Mong muốn nhận sáng thứ Bảy, chọn tôm khỏe..."
                  disabled={isSubmitting}
                  maxLength={1000}
                />
              </div>

              <div className="farm-modal__actions">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  disabled={isSubmitting}
                  onClick={onClose}
                >
                  Hủy
                </button>
                <button type="submit" className="farm-btn farm-btn--primary" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang gửi...' : 'Gửi yêu cầu mua hàng'}
                </button>
              </div>
            </form>
          )}
        </div>
      </div>
    </div>
  )
}

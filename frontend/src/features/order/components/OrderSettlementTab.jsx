import { useCallback, useEffect, useMemo, useRef, useState } from 'react'
import { CheckCircle2, RefreshCw, X } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityForInput, formatQuantityKg, parseQuantityInput } from '../../../lib/quantityFormat'
import { formatRfqDateTime, formatVnd } from '../../rfq/constants/rfqConstants'
import {
  confirmOrderSettlement,
  disputeOrderSettlement,
  fetchOrderSettlement,
  fetchOrderSettlementRevisions,
  upsertOrderSettlement,
} from '../api/orderApi'
import {
  calculateSettlementFinalVnd,
  formatWeightDiffKg,
} from '../constants/orderConstants'

const EDITABLE_ORDER_STATUSES = new Set(['in_progress', 'delivered', 'completed'])

export function OrderSettlementTab({ order, onOrderChanged }) {
  const [settlement, setSettlement] = useState(order?.settlement || null)
  const [revisions, setRevisions] = useState([])
  const [isLoading, setIsLoading] = useState(true)
  const [loadError, setLoadError] = useState('')

  const [weight, setWeight] = useState('')
  const [unitPrice, setUnitPrice] = useState(String(order?.agreed_unit_price ?? ''))
  const [adjustmentAmount, setAdjustmentAmount] = useState('0')
  const [adjustmentNote, setAdjustmentNote] = useState('')
  const [errors, setErrors] = useState({})
  const [submitError, setSubmitError] = useState('')
  const [feedback, setFeedback] = useState('')
  const [isSubmitting, setIsSubmitting] = useState(false)
  const [pendingFocusField, setPendingFocusField] = useState(null)

  const [modalMode, setModalMode] = useState(null) // 'confirm' | 'dispute' | null
  const [disputeNote, setDisputeNote] = useState('')
  const [disputeError, setDisputeError] = useState('')

  const weightRef = useRef(null)
  const priceRef = useRef(null)
  const adjRef = useRef(null)
  const noteRef = useRef(null)
  const confirmModalRef = useRef(null)
  const confirmCancelRef = useRef(null)
  const disputeModalRef = useRef(null)
  const disputeInputRef = useRef(null)

  const fieldRefs = useMemo(
    () => ({
      actual_weight_kg: weightRef,
      final_unit_price: priceRef,
      adjustment_amount: adjRef,
      adjustment_note: noteRef,
    }),
    [],
  )

  const syncFormFromSettlement = useCallback(
    (s) => {
      if (s) {
        setWeight(formatQuantityForInput(s.actual_weight_kg))
        setUnitPrice(String(s.final_unit_price ?? order?.agreed_unit_price ?? ''))
        setAdjustmentAmount(String(s.adjustment_amount ?? 0))
        setAdjustmentNote(s.adjustment_note ?? '')
      } else {
        setWeight('')
        setUnitPrice(String(order?.agreed_unit_price ?? ''))
        setAdjustmentAmount('0')
        setAdjustmentNote('')
      }
    },
    [order?.agreed_unit_price],
  )

  const loadData = useCallback(async () => {
    if (!order?.id) {
      return
    }
    setIsLoading(true)
    setLoadError('')
    try {
      const [s, revs] = await Promise.all([
        fetchOrderSettlement(order.id),
        fetchOrderSettlementRevisions(order.id),
      ])
      setSettlement(s)
      setRevisions(revs)
      syncFormFromSettlement(s)
    } catch (err) {
      setLoadError(err?.message || 'Không thể tải dữ liệu đối soát.')
    } finally {
      setIsLoading(false)
    }
  }, [order?.id, syncFormFromSettlement])

  useEffect(() => {
    loadData()
  }, [loadData])

  useEffect(() => {
    if (pendingFocusField && !isSubmitting) {
      fieldRefs[pendingFocusField]?.current?.focus()
      setPendingFocusField(null)
    }
  }, [pendingFocusField, isSubmitting, fieldRefs])

  const closeModals = () => {
    if (isSubmitting) {
      return
    }
    setModalMode(null)
    setDisputeNote('')
    setDisputeError('')
  }

  useDialogFocusTrap({
    isOpen: modalMode === 'confirm',
    containerRef: confirmModalRef,
    initialFocusRef: confirmCancelRef,
    onClose: closeModals,
  })

  useDialogFocusTrap({
    isOpen: modalMode === 'dispute',
    containerRef: disputeModalRef,
    initialFocusRef: disputeInputRef,
    onClose: closeModals,
  })

  if (isLoading) {
    return (
      <div className="farm-card" role="status" aria-live="polite">
        <p className="farm-muted">Đang tải số liệu cân thực tế &amp; đối soát...</p>
      </div>
    )
  }

  if (loadError) {
    return (
      <div className="farm-card farm-stack" role="alert">
        <p className="farm-error-text">{loadError}</p>
        <div>
          <button type="button" className="farm-btn farm-btn--secondary" onClick={loadData}>
            <RefreshCw size={16} aria-hidden="true" focusable="false" />
            <span>Thử lại</span>
          </button>
        </div>
      </div>
    )
  }

  const canEdit = EDITABLE_ORDER_STATUSES.has(order.order_status)
  const parsedWeightPreview = parseQuantityInput(weight)
  const previewFinalVnd = parsedWeightPreview.ok
    ? calculateSettlementFinalVnd(parsedWeightPreview.canonical, unitPrice, adjustmentAmount)
    : null
  const displayWeight = parsedWeightPreview.ok
    ? parsedWeightPreview.canonical
    : weight.trim() === ''
      ? settlement?.actual_weight_kg || null
      : null
  const displayPrice = unitPrice.trim() || settlement?.final_unit_price || null
  const displayFinal = previewFinalVnd ?? settlement?.final_amount ?? null

  const myParty = order.viewer_side === 'buyer' ? 'buyer' : 'seller'
  const myConf = settlement?.confirmations?.[myParty] || null
  const buyerConf = settlement?.confirmations?.buyer || null
  const sellerConf = settlement?.confirmations?.seller || null
  const hasAnyConfirmation = Boolean(buyerConf || sellerConf) || ['confirmed', 'disputed'].includes(order.settlement_status)
  const canRespond = Boolean(settlement) && order.order_status !== 'cancelled' && !myConf

  const handleSubmit = async (event) => {
    event.preventDefault()
    if (isSubmitting || !canEdit) {
      return
    }

    const clientErrors = {}
    const wTrim = weight.trim()
    const wParsed = parseQuantityInput(wTrim)
    if (!wParsed.ok) {
      clientErrors.actual_weight_kg =
        wParsed.reason === 'thousands_separator' || wParsed.reason === 'too_many_decimals'
          ? wParsed.message
          : 'Khối lượng cân thực tế phải lớn hơn 0 (tối đa 3 chữ số thập phân).'
    }

    const pTrim = unitPrice.trim()
    if (!pTrim || !/^\d+$/.test(pTrim) || Number(pTrim) <= 0) {
      clientErrors.final_unit_price = 'Đơn giá cuối cùng phải là số nguyên dương (VNĐ/kg).'
    }

    const adjTrim = adjustmentAmount.trim() || '0'
    if (!/^-?\d+$/.test(adjTrim)) {
      clientErrors.adjustment_amount = 'Khoản điều chỉnh phải là số nguyên VNĐ (có thể âm, 0 hoặc dương).'
    } else if (previewFinalVnd !== null && BigInt(previewFinalVnd) < 0n) {
      clientErrors.adjustment_amount = 'Giá trị cuối cùng sau điều chỉnh không được nhỏ hơn 0 VNĐ.'
    }

    const noteTrim = adjustmentNote.trim()
    if (hasAnyConfirmation && noteTrim.length < 5) {
      clientErrors.adjustment_note = 'Sửa số liệu sau khi đã có xác nhận/bất đồng bắt buộc nhập ghi chú (5–500 ký tự).'
    }

    if (Object.keys(clientErrors).length > 0) {
      setErrors(clientErrors)
      const firstKey = ['actual_weight_kg', 'final_unit_price', 'adjustment_amount', 'adjustment_note'].find(
        (k) => clientErrors[k],
      )
      if (firstKey) {
        fieldRefs[firstKey]?.current?.focus()
      }
      return
    }

    setIsSubmitting(true)
    setSubmitError('')
    setFeedback('')
    setErrors({})

    try {
      const response = await upsertOrderSettlement(order.id, {
        actual_weight_kg: wParsed.canonical,
        final_unit_price: Number(pTrim),
        adjustment_amount: Number(adjTrim),
        adjustment_note: noteTrim || null,
      })
      setFeedback(response?.message || 'Đã lưu số liệu đối soát.')
      await loadData()
      onOrderChanged?.()
    } catch (err) {
      if (err?.status === 422 && err?.errors) {
        const mapped = {}
        Object.entries(err.errors).forEach(([k, msgs]) => {
          if (Array.isArray(msgs) && msgs.length > 0) {
            mapped[k] = msgs[0]
          }
        })
        setErrors(mapped)
        setSubmitError(err?.message || 'Vui lòng kiểm tra lại số liệu đối soát.')
        const firstKey = Object.keys(mapped)[0]
        if (firstKey) {
          setPendingFocusField(firstKey)
        }
      } else {
        setSubmitError(err?.message || 'Không thể lưu số liệu đối soát.')
      }
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleConfirm = async () => {
    if (isSubmitting) {
      return
    }
    setIsSubmitting(true)
    setSubmitError('')
    try {
      const response = await confirmOrderSettlement(order.id)
      setModalMode(null)
      setFeedback(response?.message || 'Đã xác nhận số liệu đối soát.')
      await loadData()
      onOrderChanged?.()
    } catch (err) {
      setModalMode(null)
      setSubmitError(err?.message || 'Không thể xác nhận đối soát lúc này.')
    } finally {
      setIsSubmitting(false)
    }
  }

  const handleDispute = async (event) => {
    event.preventDefault()
    if (isSubmitting) {
      return
    }
    const trimmed = disputeNote.trim()
    if (trimmed.length < 5 || trimmed.length > 500) {
      setDisputeError('Vui lòng nhập lý do bất đồng từ 5 đến 500 ký tự.')
      disputeInputRef.current?.focus()
      return
    }
    setIsSubmitting(true)
    setDisputeError('')
    try {
      const response = await disputeOrderSettlement(order.id, trimmed)
      setModalMode(null)
      setDisputeNote('')
      setFeedback(response?.message || 'Đã ghi nhận bất đồng số liệu đối soát.')
      await loadData()
      onOrderChanged?.()
    } catch (err) {
      setDisputeError(err?.message || 'Không thể gửi báo bất đồng lúc này.')
    } finally {
      setIsSubmitting(false)
    }
  }

  return (
    <div className="farm-stack">
      {feedback ? (
        <div className="farm-alert--success" role="status" aria-live="polite">
          <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
          <span>{feedback}</span>
        </div>
      ) : null}

      {submitError ? (
        <div className="farm-alert farm-alert--error" role="alert">
          {submitError}
        </div>
      ) : null}

      <section className="order-compare-box" aria-label="Bảng đối chiếu dự kiến và thực tế">
        <h2 className="farm-card__title">
          Đối chiếu Dự kiến &amp; Thực tế {settlement ? `(Phiên bản #${settlement.revision_no})` : ''}
        </h2>
        <table className="order-compare-table">
          <thead>
            <tr>
              <th>Hạng mục</th>
              <th className="order-num-cell">Dự kiến (Thỏa thuận)</th>
              <th className="order-num-cell">Thực tế sau cân</th>
              <th className="order-num-cell">Chênh lệch</th>
            </tr>
          </thead>
          <tbody>
            <tr>
              <td>Khối lượng (kg)</td>
              <td className="order-num-cell">{formatQuantityKg(order.agreed_quantity_kg)}</td>
              <td className="order-num-cell">{displayWeight ? formatQuantityKg(displayWeight) : '—'}</td>
              <td className="order-num-cell">
                {displayWeight ? formatWeightDiffKg(displayWeight, order.agreed_quantity_kg) : '—'}
              </td>
            </tr>
            <tr>
              <td>Đơn giá (VNĐ/kg)</td>
              <td className="order-num-cell">{formatVnd(order.agreed_unit_price)}</td>
              <td className="order-num-cell">{displayPrice ? formatVnd(displayPrice) : '—'}</td>
              <td className="order-num-cell">—</td>
            </tr>
            <tr>
              <td>Điều chỉnh (VNĐ)</td>
              <td className="order-num-cell">0&nbsp;đ</td>
              <td className="order-num-cell">{formatVnd(adjustmentAmount || 0)}</td>
              <td className="order-num-cell">—</td>
            </tr>
            <tr>
              <td>
                <strong>Giá trị cuối cùng</strong>
              </td>
              <td className="order-num-cell">{formatVnd(order.estimated_total_vnd)}</td>
              <td className="order-num-cell" colSpan={2}>
                <span className="admin-price">{displayFinal !== null ? formatVnd(displayFinal) : '—'}</span>
              </td>
            </tr>
          </tbody>
        </table>
        <p className="farm-muted">
          Công thức: <strong>ROUND(Khối lượng thực tế × Đơn giá cuối cùng, 0) + Điều chỉnh</strong>. Giá trị chính thức do hệ thống CSDL tính và lưu.
        </p>
      </section>

      {settlement ? (
        <section className="farm-card farm-stack" aria-label="Xác nhận đối soát hai bên">
          <h3 className="farm-card__title">Xác nhận đối soát hai bên (Phiên bản #{settlement.revision_no})</h3>
          <div className="order-party-grid">
            <div className="farm-doc-row">
              <div>
                <strong>Xác nhận của Hộ nuôi</strong>
                <div className="farm-muted">
                  {sellerConf
                    ? `${sellerConf.decision === 'confirmed' ? 'Đã xác nhận' : 'Đã báo bất đồng'} lúc ${formatRfqDateTime(sellerConf.created_at)}`
                    : 'Chờ xác nhận'}
                </div>
                {sellerConf?.note ? <div className="farm-muted">Ghi chú: {sellerConf.note}</div> : null}
              </div>
              <StatusBadge
                label={sellerConf ? (sellerConf.decision === 'confirmed' ? 'Đã xác nhận' : 'Bất đồng') : 'Chờ'}
                tone={sellerConf ? (sellerConf.decision === 'confirmed' ? 'success' : 'danger') : 'warning'}
                icon={sellerConf ? (sellerConf.decision === 'confirmed' ? 'shieldCheck' : 'alertCircle') : 'clock'}
              />
            </div>

            <div className="farm-doc-row">
              <div>
                <strong>Xác nhận của Thương lái</strong>
                <div className="farm-muted">
                  {buyerConf
                    ? `${buyerConf.decision === 'confirmed' ? 'Đã xác nhận' : 'Đã báo bất đồng'} lúc ${formatRfqDateTime(buyerConf.created_at)}`
                    : 'Chờ xác nhận'}
                </div>
                {buyerConf?.note ? <div className="farm-muted">Ghi chú: {buyerConf.note}</div> : null}
              </div>
              <StatusBadge
                label={buyerConf ? (buyerConf.decision === 'confirmed' ? 'Đã xác nhận' : 'Bất đồng') : 'Chờ'}
                tone={buyerConf ? (buyerConf.decision === 'confirmed' ? 'success' : 'danger') : 'warning'}
                icon={buyerConf ? (buyerConf.decision === 'confirmed' ? 'shieldCheck' : 'alertCircle') : 'clock'}
              />
            </div>
          </div>

          {canRespond ? (
            <div className="farm-actions">
              <button
                type="button"
                className="farm-btn farm-btn--primary"
                onClick={() => setModalMode('confirm')}
              >
                Xác nhận số liệu đối soát
              </button>
              <button
                type="button"
                className="farm-btn farm-btn--danger"
                onClick={() => {
                  setDisputeNote('')
                  setDisputeError('')
                  setModalMode('dispute')
                }}
              >
                Báo bất đồng
              </button>
            </div>
          ) : null}
        </section>
      ) : null}

      <section className="farm-card farm-stack" aria-label="Biểu mẫu ghi nhận số liệu cân thực tế">
        <h3 className="farm-card__title">Ghi nhận / Cập nhật số liệu cân thực tế</h3>
        {!canEdit ? (
          <p className="farm-muted">
            Chỉ có thể ghi nhận cân thực tế khi đơn hàng đang ở trạng thái Đang thực hiện, Đã giao nhận hoặc Hoàn tất.
          </p>
        ) : (
          <form className="farm-stack" onSubmit={handleSubmit} noValidate>
            <div className="admin-kv-grid">
              <div className="farm-field">
                <label htmlFor="settle-weight" className="farm-field__label">
                  Khối lượng cân thực tế (kg) *
                </label>
                <input
                  ref={weightRef}
                  id="settle-weight"
                  type="text"
                  inputMode="decimal"
                  className="farm-input"
                  value={weight}
                  onChange={(e) => {
                    setWeight(e.target.value)
                    setErrors((prev) => ({ ...prev, actual_weight_kg: undefined }))
                  }}
                  aria-invalid={Boolean(errors.actual_weight_kg)}
                  disabled={isSubmitting}
                />
                {errors.actual_weight_kg ? (
                  <p className="farm-error-text" role="alert">
                    {errors.actual_weight_kg}
                  </p>
                ) : null}
              </div>

              <div className="farm-field">
                <label htmlFor="settle-price" className="farm-field__label">
                  Đơn giá cuối cùng (VNĐ/kg) *
                </label>
                <input
                  ref={priceRef}
                  id="settle-price"
                  type="text"
                  inputMode="numeric"
                  className="farm-input"
                  value={unitPrice}
                  onChange={(e) => {
                    setUnitPrice(e.target.value)
                    setErrors((prev) => ({ ...prev, final_unit_price: undefined }))
                  }}
                  aria-invalid={Boolean(errors.final_unit_price)}
                  disabled={isSubmitting}
                />
                {errors.final_unit_price ? (
                  <p className="farm-error-text" role="alert">
                    {errors.final_unit_price}
                  </p>
                ) : null}
              </div>

              <div className="farm-field">
                <label htmlFor="settle-adjustment" className="farm-field__label">
                  Khoản điều chỉnh (VNĐ, có thể âm)
                </label>
                <input
                  ref={adjRef}
                  id="settle-adjustment"
                  type="text"
                  inputMode="numeric"
                  className="farm-input"
                  value={adjustmentAmount}
                  onChange={(e) => {
                    setAdjustmentAmount(e.target.value)
                    setErrors((prev) => ({ ...prev, adjustment_amount: undefined }))
                  }}
                  aria-invalid={Boolean(errors.adjustment_amount)}
                  disabled={isSubmitting}
                />
                {errors.adjustment_amount ? (
                  <p className="farm-error-text" role="alert">
                    {errors.adjustment_amount}
                  </p>
                ) : null}
              </div>
            </div>

            <div className="farm-field">
              <label htmlFor="settle-note" className="farm-field__label">
                Ghi chú điều chỉnh {hasAnyConfirmation ? '(bắt buộc 5–500 ký tự khi tạo phiên bản mới) *' : '(tùy chọn)'}
              </label>
              <textarea
                ref={noteRef}
                id="settle-note"
                rows={2}
                className="farm-textarea"
                value={adjustmentNote}
                onChange={(e) => {
                  setAdjustmentNote(e.target.value)
                  setErrors((prev) => ({ ...prev, adjustment_note: undefined }))
                }}
                aria-invalid={Boolean(errors.adjustment_note)}
                disabled={isSubmitting}
              />
              {errors.adjustment_note ? (
                <p className="farm-error-text" role="alert">
                  {errors.adjustment_note}
                </p>
              ) : null}
            </div>

            <div>
              <button
                type="submit"
                className={canRespond ? 'farm-btn farm-btn--secondary' : 'farm-btn farm-btn--primary'}
                disabled={isSubmitting}
              >
                {isSubmitting ? 'Đang lưu...' : 'Lưu số liệu đối soát'}
              </button>
            </div>
          </form>
        )}
      </section>

      {revisions.length > 0 ? (
        <section className="farm-card farm-stack" aria-label="Lịch sử phiên bản đối soát">
          <h3 className="farm-card__title">Lịch sử các phiên bản đối soát</h3>
          <ul className="admin-timeline">
            {revisions.map((rev) => (
              <li key={rev.revision_no} className="admin-timeline__item">
                <div className="farm-card__header">
                  <strong>Phiên bản #{rev.revision_no}</strong>
                  <span className="admin-price">{formatVnd(rev.final_amount)}</span>
                </div>
                <p className="farm-muted">
                  {formatQuantityKg(rev.actual_weight_kg)} × {formatVnd(rev.final_unit_price)}/kg · Điều chỉnh:{' '}
                  {formatVnd(rev.adjustment_amount)} · Người ghi: {rev.recorded_by || '—'} ({formatRfqDateTime(rev.recorded_at)})
                </p>
                {rev.adjustment_note ? (
                  <p className="farm-muted">Ghi chú: {rev.adjustment_note}</p>
                ) : null}
              </li>
            ))}
          </ul>
        </section>
      ) : null}

      {modalMode === 'confirm' ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModals()
            }
          }}
        >
          <div
            ref={confirmModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="confirm-settle-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="confirm-settle-title" className="farm-card__title">
                Xác nhận số liệu đối soát (Phiên bản #{settlement?.revision_no})
              </h2>
              <button type="button" className="farm-icon-btn" aria-label="Đóng" onClick={closeModals}>
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <p className="farm-muted">
              Bạn xác nhận đồng ý với khối lượng thực tế <strong>{formatQuantityKg(settlement?.actual_weight_kg)}</strong> và tổng giá trị cuối cùng{' '}
              <strong className="admin-price">{formatVnd(settlement?.final_amount)}</strong>.
            </p>
            <div className="farm-modal__actions">
              <button ref={confirmCancelRef} type="button" className="farm-btn farm-btn--secondary" onClick={closeModals}>
                Quay lại
              </button>
              <button type="button" className="farm-btn farm-btn--primary" onClick={handleConfirm} disabled={isSubmitting}>
                {isSubmitting ? 'Đang xác nhận...' : 'Xác nhận đồng ý'}
              </button>
            </div>
          </div>
        </div>
      ) : null}

      {modalMode === 'dispute' ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              closeModals()
            }
          }}
        >
          <div
            ref={disputeModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="dispute-settle-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="dispute-settle-title" className="farm-card__title">
                Báo bất đồng số liệu đối soát
              </h2>
              <button type="button" className="farm-icon-btn" aria-label="Đóng" onClick={closeModals}>
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>
            <form className="farm-stack" onSubmit={handleDispute} noValidate>
              <div className="farm-field">
                <label htmlFor="dispute-settle-note" className="farm-field__label">
                  Lý do bất đồng (5–500 ký tự) *
                </label>
                <textarea
                  ref={disputeInputRef}
                  id="dispute-settle-note"
                  rows={3}
                  className="farm-textarea"
                  value={disputeNote}
                  onChange={(e) => {
                    setDisputeNote(e.target.value)
                    setDisputeError('')
                  }}
                  aria-invalid={Boolean(disputeError)}
                />
                {disputeError ? (
                  <p className="farm-error-text" role="alert">
                    {disputeError}
                  </p>
                ) : null}
              </div>
              <div className="farm-modal__actions">
                <button type="button" className="farm-btn farm-btn--secondary" onClick={closeModals}>
                  Hủy
                </button>
                <button type="submit" className="farm-btn farm-btn--danger" disabled={isSubmitting}>
                  {isSubmitting ? 'Đang gửi...' : 'Gửi báo bất đồng'}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </div>
  )
}

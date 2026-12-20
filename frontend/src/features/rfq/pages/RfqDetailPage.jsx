import { useCallback, useEffect, useRef, useState } from 'react'
import { Link, useNavigate, useParams } from 'react-router-dom'
import { CheckCircle2, Phone, RefreshCw, X } from 'lucide-react'
import { ROLE_CODES } from '../../../constants/auth'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { TraderWorkspaceLayout } from '../../trader'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { formatQuantityKg, formatReferencePriceVnd } from '../../supply/constants/supplyConstants'
import { createOrderFromRfq } from '../../order/api/orderApi'
import { cancelRfq, fetchRfqDetail, fetchRfqPartnerContact, rejectRfq } from '../api/rfqApi'
import {
  RFQ_LIMITS,
  RFQ_STATUS_META,
  formatRfqDateTime,
  formatVnd,
} from '../constants/rfqConstants'
import { QuotationTimeline } from '../components/QuotationTimeline'
import { RfqActionPanel } from '../components/RfqActionPanel'
import '../rfq.css'
import '../../admin/admin.css'

const ACTIVE_STATUSES = new Set(['sent', 'quoted', 'responding'])

export function RfqDetailPage({ roleContext = ROLE_CODES.TRADER }) {
  const { id } = useParams()
  const navigate = useNavigate()
  const [rfq, setRfq] = useState(null)
  const [isLoading, setIsLoading] = useState(true)
  const [notFound, setNotFound] = useState(false)
  const [errorMessage, setErrorMessage] = useState('')
  const [feedback, setFeedback] = useState('')
  const [conflictNotice, setConflictNotice] = useState('')
  const [isCreatingOrder, setIsCreatingOrder] = useState(false)
  const [orderError, setOrderError] = useState('')

  const [partnerContact, setPartnerContact] = useState(null)
  const [isLoadingContact, setIsLoadingContact] = useState(false)
  const [contactError, setContactError] = useState('')

  const [closeModalMode, setCloseModalMode] = useState(null) // 'reject_rfq' | 'cancel_rfq' | null
  const [closeReason, setCloseReason] = useState('')
  const [closeError, setCloseError] = useState('')
  const [isClosing, setIsClosing] = useState(false)

  const closeModalRef = useRef(null)
  const closeInputRef = useRef(null)

  const isTrader = roleContext === ROLE_CODES.TRADER
  const listPath = isTrader ? '/thuong-lai/rfq' : '/ho-nuoi/rfq'
  const WorkspaceLayout = isTrader ? TraderWorkspaceLayout : FarmerWorkspaceLayout

  const loadDetail = useCallback(async () => {
    setIsLoading(true)
    setNotFound(false)
    setErrorMessage('')
    try {
      const data = await fetchRfqDetail(id)
      if (!data) {
        setNotFound(true)
      } else {
        setRfq(data)
      }
    } catch (err) {
      if (err?.status === 404 || err?.status === 403) {
        setNotFound(true)
      } else {
        setErrorMessage(err?.message || 'Không thể tải chi tiết yêu cầu báo giá.')
      }
    } finally {
      setIsLoading(false)
    }
  }, [id])

  useEffect(() => {
    setPartnerContact(null)
    setContactError('')
    setFeedback('')
    setConflictNotice('')
    loadDetail()
  }, [loadDetail])

  const dismissCloseModal = () => {
    if (isClosing) {
      return
    }
    setCloseModalMode(null)
    setCloseReason('')
    setCloseError('')
  }

  useDialogFocusTrap({
    isOpen: Boolean(closeModalMode),
    containerRef: closeModalRef,
    initialFocusRef: closeInputRef,
    onClose: dismissCloseModal,
  })

  const handleUpdated = (msg, updatedRfq = null) => {
    setConflictNotice('')
    setFeedback(msg || 'Đã cập nhật thành công.')
    if (updatedRfq) {
      setRfq(updatedRfq)
    } else {
      loadDetail()
    }
  }

  const handleConflict = (msg) => {
    setFeedback('')
    setConflictNotice(msg)
    loadDetail()
  }

  const handleViewContact = async () => {
    if (!rfq || isLoadingContact) {
      return
    }
    setIsLoadingContact(true)
    setContactError('')
    try {
      const data = await fetchRfqPartnerContact(rfq.id)
      setPartnerContact(data)
    } catch (err) {
      setContactError(err?.message || 'Không thể tải thông tin liên hệ đối tác lúc này.')
    } finally {
      setIsLoadingContact(false)
    }
  }

  const handleCreateOrder = async () => {
    if (!rfq || isCreatingOrder) {
      return
    }
    setIsCreatingOrder(true)
    setOrderError('')
    try {
      const res = await createOrderFromRfq(rfq.id)
      const createdId = res?.data?.id
      if (createdId) {
        navigate(`${isTrader ? '/thuong-lai/don-hang' : '/ho-nuoi/don-hang'}/${createdId}`)
      } else {
        loadDetail()
      }
    } catch (err) {
      setOrderError(err?.message || 'Không thể tạo đơn hàng từ thỏa thuận này.')
    } finally {
      setIsCreatingOrder(false)
    }
  }

  const handleCloseRfqSubmit = async (event) => {
    event.preventDefault()
    if (!rfq || isClosing) {
      return
    }
    const trimmed = closeReason.trim()
    if (closeModalMode === 'reject_rfq') {
      if (trimmed.length < RFQ_LIMITS.REASON_MIN || trimmed.length > RFQ_LIMITS.REASON_MAX) {
        setCloseError(`Vui lòng nhập lý do từ chối từ ${RFQ_LIMITS.REASON_MIN} đến ${RFQ_LIMITS.REASON_MAX} ký tự.`)
        closeInputRef.current?.focus()
        return
      }
    } else if (trimmed.length > RFQ_LIMITS.REASON_MAX) {
      setCloseError(`Lý do hủy tối đa ${RFQ_LIMITS.REASON_MAX} ký tự.`)
      closeInputRef.current?.focus()
      return
    }

    setIsClosing(true)
    setCloseError('')
    try {
      const response =
        closeModalMode === 'reject_rfq'
          ? await rejectRfq(rfq.id, trimmed)
          : await cancelRfq(rfq.id, trimmed)
      setCloseModalMode(null)
      setCloseReason('')
      handleUpdated(response?.message || 'Đã cập nhật trạng thái RFQ.', response?.data || null)
    } catch (err) {
      if (err?.status === 409) {
        setCloseModalMode(null)
        handleConflict(err?.message || 'Trạng thái RFQ đã thay đổi. Hệ thống đã tải lại dữ liệu mới nhất.')
      } else {
        setCloseError(err?.message || 'Không thể thực hiện thao tác này.')
      }
    } finally {
      setIsClosing(false)
    }
  }

  const displayKey = rfq ? rfq.display_status || rfq.status : 'sent'
  const statusMeta = RFQ_STATUS_META[displayKey] || RFQ_STATUS_META.sent
  const canFarmerRejectInitial =
    rfq && rfq.viewer_side === 'seller' && rfq.status === 'sent' && !rfq.is_expired
  const canTraderCancel =
    rfq && rfq.viewer_side === 'buyer' && ACTIVE_STATUSES.has(rfq.status) && !rfq.is_expired

  return (
    <WorkspaceLayout
      activeNavId="rfqs"
      pageTitle={rfq ? `Thương lượng ${rfq.code}` : 'Chi tiết yêu cầu báo giá'}
      pageSubtitle="Theo dõi lịch sử các phiên bản báo giá bất biến, gửi đề xuất điều chỉnh hoặc chốt thỏa thuận."
      breadcrumbLabel={rfq ? rfq.code : 'Chi tiết RFQ'}
      headerAction={
        <Link className="farm-btn farm-btn--secondary farm-btn--compact" to={listPath}>
          Quay lại danh sách RFQ
        </Link>
      }
    >
      {isLoading ? (
        <div className="farm-card" role="status" aria-live="polite">
          <p className="farm-muted">Đang tải chi tiết yêu cầu báo giá...</p>
        </div>
      ) : notFound ? (
        <div className="farm-card farm-stack">
          <p className="farm-muted">Không tìm thấy yêu cầu báo giá hoặc bạn không có quyền truy cập mục này.</p>
          <div>
            <Link className="farm-btn farm-btn--secondary" to={listPath}>
              Quay về danh sách RFQ
            </Link>
          </div>
        </div>
      ) : errorMessage ? (
        <div className="farm-card farm-stack" role="alert">
          <p className="farm-error-text">{errorMessage}</p>
          <div>
            <button type="button" className="farm-btn farm-btn--secondary" onClick={loadDetail}>
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        </div>
      ) : rfq ? (
        <div className="farm-stack">
          {feedback ? (
            <div className="farm-alert--success" role="status" aria-live="polite">
              <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
              <span>{feedback}</span>
            </div>
          ) : null}

          {conflictNotice ? (
            <div className="farm-alert farm-alert--error" role="alert">
              {conflictNotice}
            </div>
          ) : null}

          <div className="rfq-detail-grid">
            <aside className="farm-card farm-stack" aria-label="Tóm tắt yêu cầu báo giá">
              <div className="farm-card__header">
                <strong>{rfq.code}</strong>
                <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
              </div>

              <div className="farm-stack">
                <div>
                  <span className="farm-muted">Nguồn cung</span>
                  <div>
                    <strong>{rfq.listing?.title || rfq.species?.name || 'Nguồn cung'}</strong>
                  </div>
                  <div className="farm-muted">
                    {rfq.species?.name}
                    {rfq.size_grade?.name ? ` · ${rfq.size_grade.name}` : ''}
                    {rfq.listing?.area?.name ? ` · ${rfq.listing.area.name}` : ''}
                  </div>
                </div>

                <div>
                  <span className="farm-muted">Giá tham khảo tin đăng</span>
                  <div>
                    <strong>{formatReferencePriceVnd(rfq.listing?.reference_price)}</strong>
                  </div>
                </div>

                <div>
                  <span className="farm-muted">Số lượng yêu cầu</span>
                  <div>
                    <strong>{formatQuantityKg(rfq.requested_quantity_kg)}</strong>
                    {rfq.listing?.available_quantity_kg ? (
                      <span className="farm-muted">
                        {' '}
                        (còn {formatQuantityKg(rfq.listing.available_quantity_kg)})
                      </span>
                    ) : null}
                  </div>
                </div>

                {rfq.target_unit_price ? (
                  <div>
                    <span className="farm-muted">Đơn giá mong muốn</span>
                    <div>
                      <strong>{formatVnd(rfq.target_unit_price)}/kg</strong>
                    </div>
                  </div>
                ) : null}

                <div>
                  <span className="farm-muted">Ngày dự kiến cần hàng</span>
                  <div>
                    <strong>{rfq.needed_by_date || '—'}</strong>
                  </div>
                </div>

                <div>
                  <span className="farm-muted">Hạn hiệu lực</span>
                  <div>
                    <strong>{formatRfqDateTime(rfq.deadline_at)}</strong>
                  </div>
                </div>

                <div>
                  <span className="farm-muted">{isTrader ? 'Hộ nuôi' : 'Thương lái'}</span>
                  <div>
                    <strong>
                      {isTrader
                        ? rfq.counterparty?.name || '—'
                        : rfq.counterparty?.full_name || '—'}
                    </strong>
                    {!isTrader && rfq.counterparty?.business_name ? (
                      <div className="farm-muted">{rfq.counterparty.business_name}</div>
                    ) : null}
                  </div>
                </div>

                {rfq.note ? (
                  <div>
                    <span className="farm-muted">Ghi chú RFQ</span>
                    <p>{rfq.note}</p>
                  </div>
                ) : null}
              </div>

              {canFarmerRejectInitial ? (
                <button
                  type="button"
                  className="farm-btn farm-btn--danger farm-btn--compact"
                  onClick={() => {
                    setCloseReason('')
                    setCloseError('')
                    setCloseModalMode('reject_rfq')
                  }}
                >
                  Từ chối RFQ
                </button>
              ) : null}

              {canTraderCancel ? (
                <button
                  type="button"
                  className="farm-btn farm-btn--danger farm-btn--compact"
                  onClick={() => {
                    setCloseReason('')
                    setCloseError('')
                    setCloseModalMode('cancel_rfq')
                  }}
                >
                  Hủy RFQ
                </button>
              ) : null}
            </aside>

            <div className="farm-stack">
              {rfq.status === 'accepted' && rfq.agreement ? (
                <section className="farm-card farm-stack" aria-label="Thỏa thuận đã chốt">
                  <div className="farm-alert--success">
                    <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
                    <span>
                      <strong>Thỏa thuận đã được chốt (phiên bản V{rfq.agreement.version_no})</strong>
                    </span>
                  </div>

                  <div className="admin-kv-grid">
                    <div>
                      <span className="farm-muted">Đơn giá thỏa thuận</span>
                      <div>
                        <span className="rfq-price">{formatVnd(rfq.agreement.unit_price)}/kg</span>
                      </div>
                    </div>
                    <div>
                      <span className="farm-muted">Số lượng thỏa thuận</span>
                      <div>
                        <strong>{formatQuantityKg(rfq.agreement.quantity_kg)}</strong>
                      </div>
                    </div>
                    <div>
                      <span className="farm-muted">Giá trị tạm tính</span>
                      <div>
                        <strong>{formatVnd(rfq.agreement.estimated_total_vnd)}</strong>
                      </div>
                    </div>
                    <div>
                      <span className="farm-muted">Chốt lúc</span>
                      <div>
                        <strong>{formatRfqDateTime(rfq.agreement.confirmed_at)}</strong>
                      </div>
                    </div>
                  </div>

                  {rfq.agreement.delivery_terms ? (
                    <p className="farm-muted">
                      <strong>Điều kiện giao nhận:</strong> {rfq.agreement.delivery_terms}
                    </p>
                  ) : null}
                  {rfq.agreement.payment_terms ? (
                    <p className="farm-muted">
                      <strong>Thanh toán ngoại tuyến:</strong> {rfq.agreement.payment_terms}
                    </p>
                  ) : null}
                  {rfq.agreement.delivery_date ? (
                    <p className="farm-muted">
                      <strong>Ngày giao dự kiến:</strong> {rfq.agreement.delivery_date}
                    </p>
                  ) : null}

                  {rfq.order_id ? (
                    <div>
                      <Link
                        className="farm-btn farm-btn--primary"
                        to={`${isTrader ? '/thuong-lai/don-hang' : '/ho-nuoi/don-hang'}/${rfq.order_id}`}
                      >
                        Xem đơn hàng đã tạo
                      </Link>
                    </div>
                  ) : (
                    <div className="farm-stack">
                      <div>
                        <button
                          type="button"
                          className="farm-btn farm-btn--secondary"
                          onClick={handleCreateOrder}
                          disabled={isCreatingOrder}
                        >
                          {isCreatingOrder ? 'Đang tạo đơn hàng...' : 'Tạo đơn hàng từ thỏa thuận'}
                        </button>
                      </div>
                      {orderError ? (
                        <p className="farm-error-text" role="alert">
                          {orderError}
                        </p>
                      ) : null}
                    </div>
                  )}

                  {rfq.can_view_contact ? (
                    <div className="farm-stack">
                      {!partnerContact ? (
                        <div>
                          <button
                            type="button"
                            className="farm-btn farm-btn--primary"
                            onClick={handleViewContact}
                            disabled={isLoadingContact}
                          >
                            <Phone size={16} aria-hidden="true" focusable="false" />
                            <span>
                              {isLoadingContact
                                ? 'Đang tải liên hệ đối tác...'
                                : 'Xem thông tin liên hệ đối tác'}
                            </span>
                          </button>
                        </div>
                      ) : (
                        <div className="rfq-contact-card" role="region" aria-label="Thông tin liên hệ đối tác">
                          <strong>Thông tin liên hệ đối tác</strong>
                          <p>
                            Họ tên: <strong>{partnerContact.full_name || '—'}</strong>
                          </p>
                          {partnerContact.farm_name ? (
                            <p>Hộ nuôi: {partnerContact.farm_name}</p>
                          ) : null}
                          {partnerContact.business_name ? (
                            <p>Đơn vị: {partnerContact.business_name}</p>
                          ) : null}
                          <p>
                            Số điện thoại: <strong>{partnerContact.phone || 'Chưa cập nhật'}</strong>
                          </p>
                          <p className="farm-muted">
                            Lượt xem thông tin liên hệ được ghi nhận vào nhật ký kiểm toán hệ thống.
                          </p>
                        </div>
                      )}
                      {contactError ? (
                        <p className="farm-error-text" role="alert">
                          {contactError}
                        </p>
                      ) : null}
                    </div>
                  ) : null}
                </section>
              ) : null}

              <RfqActionPanel rfq={rfq} onUpdated={handleUpdated} onConflict={handleConflict} />

              <section className="farm-stack" aria-label="Dòng thời gian báo giá">
                <h2 className="farm-card__title">Lịch sử phiên bản báo giá</h2>
                <QuotationTimeline quotations={rfq.quotations} isRfqExpired={Boolean(rfq.is_expired)} />
              </section>
            </div>
          </div>
        </div>
      ) : null}

      {closeModalMode ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(e) => {
            if (e.target === e.currentTarget) {
              dismissCloseModal()
            }
          }}
        >
          <div
            ref={closeModalRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="close-rfq-modal-title"
            tabIndex={-1}
          >
            <div className="farm-modal__header">
              <h2 id="close-rfq-modal-title" className="farm-card__title">
                {closeModalMode === 'reject_rfq' ? 'Từ chối yêu cầu báo giá' : 'Hủy yêu cầu báo giá'}
              </h2>
              <button
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng hộp thoại"
                onClick={dismissCloseModal}
                disabled={isClosing}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            <form className="farm-stack" onSubmit={handleCloseRfqSubmit} noValidate>
              <div className="farm-field">
                <label htmlFor="close-rfq-reason" className="farm-field__label">
                  {closeModalMode === 'reject_rfq'
                    ? `Lý do từ chối (${RFQ_LIMITS.REASON_MIN}–${RFQ_LIMITS.REASON_MAX} ký tự) *`
                    : `Lý do hủy (tùy chọn, tối đa ${RFQ_LIMITS.REASON_MAX} ký tự)`}
                </label>
                <textarea
                  ref={closeInputRef}
                  id="close-rfq-reason"
                  rows={3}
                  className="farm-textarea"
                  value={closeReason}
                  onChange={(e) => {
                    setCloseReason(e.target.value)
                    setCloseError('')
                  }}
                  aria-invalid={Boolean(closeError)}
                  disabled={isClosing}
                />
                {closeError ? (
                  <p className="farm-error-text" role="alert">
                    {closeError}
                  </p>
                ) : null}
              </div>

              <div className="farm-modal__actions">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary"
                  onClick={dismissCloseModal}
                  disabled={isClosing}
                >
                  Quay lại
                </button>
                <button type="submit" className="farm-btn farm-btn--danger" disabled={isClosing}>
                  {isClosing
                    ? 'Đang xử lý...'
                    : closeModalMode === 'reject_rfq'
                      ? 'Xác nhận từ chối RFQ'
                      : 'Xác nhận hủy RFQ'}
                </button>
              </div>
            </form>
          </div>
        </div>
      ) : null}
    </WorkspaceLayout>
  )
}

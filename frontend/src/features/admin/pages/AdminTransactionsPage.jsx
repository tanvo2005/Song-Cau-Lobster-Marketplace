import { useCallback, useEffect, useRef, useState } from 'react'
import { Eye, RefreshCw, X } from 'lucide-react'
import { formatQuantityKg } from '../../../lib/quantityFormat'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { useDialogFocusTrap } from '../../farm/hooks/useDialogFocusTrap'
import { fetchAdminRfqDetail, fetchAdminRfqs } from '../api/adminApi'
import { AdminOrdersMonitorTab } from '../components/AdminOrdersMonitorTab'
import { AdminWorkspaceLayout } from '../components/AdminWorkspaceLayout'
import {
  ADMIN_QUOTATION_STATUS_META,
  ADMIN_RFQ_STATUS_META,
  formatAdminDateTime,
  formatAdminVnd,
} from '../constants/adminConstants'

export function AdminTransactionsPage() {
  const [activeTab, setActiveTab] = useState('rfq')
  const [statusInput, setStatusInput] = useState('')
  const [codeInput, setCodeInput] = useState('')
  const [dateFromInput, setDateFromInput] = useState('')
  const [dateToInput, setDateToInput] = useState('')
  const [appliedFilters, setAppliedFilters] = useState({
    status: '',
    code: '',
    dateFrom: '',
    dateTo: '',
  })
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [loading, setLoading] = useState(true)
  const [error, setError] = useState('')

  const [selectedDetail, setSelectedDetail] = useState(null)
  const [detailLoading, setDetailLoading] = useState(false)
  const [detailError, setDetailError] = useState('')

  const dialogRef = useRef(null)
  const closeBtnRef = useRef(null)

  const loadRfqs = useCallback(async (filters, targetPage) => {
    setLoading(true)
    setError('')
    try {
      const response = await fetchAdminRfqs({
        ...filters,
        page: targetPage,
        perPage: 20,
      })
      setItems(Array.isArray(response?.data) ? response.data : [])
      setMeta(response?.meta || { current_page: targetPage, last_page: 1, per_page: 20, total: 0 })
    } catch (err) {
      setError(err?.message || 'Không thể tải danh sách yêu cầu báo giá.')
    } finally {
      setLoading(false)
    }
  }, [])

  useEffect(() => {
    loadRfqs(appliedFilters, page)
  }, [appliedFilters, page, loadRfqs])

  const closeModal = useCallback(() => {
    setSelectedDetail(null)
    setDetailError('')
  }, [])

  useDialogFocusTrap({
    isOpen: selectedDetail !== null || detailLoading,
    containerRef: dialogRef,
    initialFocusRef: closeBtnRef,
    onClose: closeModal,
  })

  function handleFilterSubmit(event) {
    event.preventDefault()
    setPage(1)
    setAppliedFilters({
      status: statusInput,
      code: codeInput.trim(),
      dateFrom: dateFromInput,
      dateTo: dateToInput,
    })
  }

  function handleResetFilters() {
    setStatusInput('')
    setCodeInput('')
    setDateFromInput('')
    setDateToInput('')
    setPage(1)
    setAppliedFilters({ status: '', code: '', dateFrom: '', dateTo: '' })
  }

  async function handleOpenDetail(rfqId) {
    setDetailLoading(true)
    setDetailError('')
    try {
      const detail = await fetchAdminRfqDetail(rfqId)
      setSelectedDetail(detail)
    } catch (err) {
      setDetailError(err?.message || 'Không thể tải chi tiết yêu cầu báo giá.')
    } finally {
      setDetailLoading(false)
    }
  }

  return (
    <AdminWorkspaceLayout
      activeNavId="transactions"
      pageTitle="Giám sát giao dịch"
      pageSubtitle="Theo dõi quá trình trao đổi yêu cầu báo giá (RFQ) và thương lượng giữa hộ nuôi và thương lái."
      breadcrumbLabel="Giám sát giao dịch"
      headerAction={<StatusBadge label="Chỉ xem" tone="mint" icon="eye" />}
    >
      <div className="farm-stack">
        <div className="admin-readonly-banner" role="note">
          <Eye size={18} aria-hidden="true" focusable="false" />
          <span>
            Chế độ Chỉ xem (FR51): Quản trị viên giám sát lịch sử trao đổi để hỗ trợ và giải quyết tranh chấp; mọi lượt xem chi tiết RFQ đều được ghi nhận vào nhật ký kiểm toán.
          </span>
        </div>

        <div className="farm-filter-bar" role="tablist" aria-label="Nhóm giao dịch giám sát">
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'rfq'}
            className={`farm-btn farm-btn--compact ${activeTab === 'rfq' ? 'farm-btn--primary' : 'farm-btn--ghost'}`}
            onClick={() => setActiveTab('rfq')}
          >
            Yêu cầu báo giá (RFQ)
          </button>
          <button
            type="button"
            role="tab"
            aria-selected={activeTab === 'orders'}
            className={`farm-btn farm-btn--compact ${activeTab === 'orders' ? 'farm-btn--primary' : 'farm-btn--ghost'}`}
            onClick={() => setActiveTab('orders')}
          >
            Đơn hàng
          </button>
        </div>

        {activeTab === 'orders' ? <AdminOrdersMonitorTab /> : (
          <>

        <form className="farm-card farm-stack" onSubmit={handleFilterSubmit}>
          <div className="admin-kv-grid">
            <div className="farm-field">
              <label htmlFor="admin-rfq-code" className="farm-field__label">
                Tìm mã RFQ
              </label>
              <input
                id="admin-rfq-code"
                type="text"
                className="farm-input"
                placeholder="VD: RFQ-20261220"
                value={codeInput}
                onChange={(event) => setCodeInput(event.target.value)}
              />
            </div>

            <div className="farm-field">
              <label htmlFor="admin-rfq-status" className="farm-field__label">
                Trạng thái
              </label>
              <select
                id="admin-rfq-status"
                className="farm-input"
                value={statusInput}
                onChange={(event) => setStatusInput(event.target.value)}
              >
                <option value="">Tất cả trạng thái</option>
                {Object.entries(ADMIN_RFQ_STATUS_META).map(([key, info]) => (
                  <option key={key} value={key}>
                    {info.label}
                  </option>
                ))}
              </select>
            </div>

            <div className="farm-field">
              <label htmlFor="admin-rfq-date-from" className="farm-field__label">
                Từ ngày
              </label>
              <input
                id="admin-rfq-date-from"
                type="date"
                className="farm-input"
                value={dateFromInput}
                onChange={(event) => setDateFromInput(event.target.value)}
              />
            </div>

            <div className="farm-field">
              <label htmlFor="admin-rfq-date-to" className="farm-field__label">
                Đến ngày
              </label>
              <input
                id="admin-rfq-date-to"
                type="date"
                className="farm-input"
                value={dateToInput}
                onChange={(event) => setDateToInput(event.target.value)}
              />
            </div>
          </div>

          <div className="farm-modal__actions">
            <button type="button" className="farm-btn farm-btn--secondary farm-btn--compact" onClick={handleResetFilters}>
              Đặt lại
            </button>
            <button type="submit" className="farm-btn farm-btn--primary farm-btn--compact">
              Áp dụng lọc
            </button>
          </div>
        </form>

        {loading ? (
          <div className="farm-card" aria-busy="true">
            <p className="farm-muted">Đang tải danh sách yêu cầu báo giá...</p>
          </div>
        ) : error ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{error}</p>
            <div>
              <button
                type="button"
                className="farm-btn farm-btn--secondary"
                onClick={() => loadRfqs(appliedFilters, page)}
              >
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <h2 className="farm-card__title">Chưa có yêu cầu báo giá nào</h2>
            <p className="farm-muted">Không tìm thấy yêu cầu báo giá phù hợp với bộ lọc hiện tại.</p>
          </div>
        ) : (
          <div className="farm-stack">
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th scope="col">Mã RFQ</th>
                    <th scope="col">Hộ nuôi</th>
                    <th scope="col">Thương lái</th>
                    <th scope="col">Sản phẩm & SL</th>
                    <th scope="col">Cập nhật</th>
                    <th scope="col">Trạng thái</th>
                    <th scope="col">Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((item) => {
                    const effectiveStatus = item.display_status || item.status
                    const statusMeta = ADMIN_RFQ_STATUS_META[effectiveStatus] || {
                      label: effectiveStatus,
                      tone: 'neutral',
                      icon: 'fileQuestion',
                    }
                    return (
                      <tr key={item.id}>
                        <td>
                          <strong>{item.code}</strong>
                        </td>
                        <td>
                          <div>{item.seller_farm?.name || '—'}</div>
                          <div className="farm-muted">{item.seller_farm?.area?.name || ''}</div>
                        </td>
                        <td>
                          <div>{item.buyer?.display_name || '—'}</div>
                          {item.buyer?.business_name ? (
                            <div className="farm-muted">{item.buyer.business_name}</div>
                          ) : null}
                        </td>
                        <td>
                          <div>{item.species?.name || '—'}</div>
                          <div className="farm-muted">{formatQuantityKg(item.requested_quantity_kg)}</div>
                        </td>
                        <td>{formatAdminDateTime(item.updated_at)}</td>
                        <td>
                          <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                        </td>
                        <td>
                          <button
                            type="button"
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            onClick={() => handleOpenDetail(item.id)}
                          >
                            Xem chi tiết
                          </button>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((item) => {
                const effectiveStatus = item.display_status || item.status
                const statusMeta = ADMIN_RFQ_STATUS_META[effectiveStatus] || {
                  label: effectiveStatus,
                  tone: 'neutral',
                  icon: 'fileQuestion',
                }
                return (
                  <article key={item.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <div>
                        <h2 className="farm-card__title">{item.code}</h2>
                        <p className="farm-muted">
                          {item.seller_farm?.name || '—'} ↔ {item.buyer?.display_name || '—'}
                        </p>
                      </div>
                      <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                    </div>
                    <p className="farm-muted">
                      {item.species?.name || '—'} · {formatQuantityKg(item.requested_quantity_kg)} ·{' '}
                      {formatAdminDateTime(item.updated_at)}
                    </p>
                    <button
                      type="button"
                      className="farm-btn farm-btn--secondary"
                      onClick={() => handleOpenDetail(item.id)}
                    >
                      Xem chi tiết
                    </button>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-muted">
                  Trang {meta.current_page} / {meta.last_page} ({meta.total} yêu cầu)
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => p + 1)}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </div>
        )}
          </>
        )}
      </div>

      {selectedDetail !== null || detailLoading ? (
        <div
          className="farm-modal-backdrop"
          role="presentation"
          onClick={(event) => {
            if (event.target === event.currentTarget) {
              closeModal()
            }
          }}
        >
          <div
            ref={dialogRef}
            className="farm-modal"
            role="dialog"
            aria-modal="true"
            aria-labelledby="admin-rfq-modal-title"
          >
            <div className="farm-modal__header">
              <div>
                <h2 id="admin-rfq-modal-title" className="farm-card__title">
                  {selectedDetail ? `Chi tiết ${selectedDetail.code}` : 'Đang tải chi tiết RFQ...'}
                </h2>
                <StatusBadge label="Chỉ xem" tone="mint" icon="eye" />
              </div>
              <button
                ref={closeBtnRef}
                type="button"
                className="farm-icon-btn"
                aria-label="Đóng chi tiết RFQ"
                onClick={closeModal}
              >
                <X size={20} aria-hidden="true" focusable="false" />
              </button>
            </div>

            {detailLoading ? (
              <p className="farm-muted">Đang tải lịch sử thương lượng...</p>
            ) : detailError ? (
              <p className="farm-error-text" role="alert">
                {detailError}
              </p>
            ) : selectedDetail ? (
              <div className="farm-stack">
                <div className="admin-kv-grid">
                  <div>
                    <span className="farm-muted">Hộ nuôi</span>
                    <div>
                      <strong>{selectedDetail.seller_farm?.name || '—'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Thương lái</span>
                    <div>
                      <strong>{selectedDetail.buyer?.display_name || '—'}</strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Sản phẩm & SL yêu cầu</span>
                    <div>
                      <strong>
                        {selectedDetail.species?.name || '—'} · {formatQuantityKg(selectedDetail.requested_quantity_kg)}
                      </strong>
                    </div>
                  </div>
                  <div>
                    <span className="farm-muted">Hạn hiệu lực</span>
                    <div>
                      <strong>{formatAdminDateTime(selectedDetail.deadline_at)}</strong>
                    </div>
                  </div>
                </div>

                {selectedDetail.note ? (
                  <p>
                    <strong>Ghi chú RFQ:</strong> {selectedDetail.note}
                  </p>
                ) : null}

                {selectedDetail.close_reason ? (
                  <p>
                    <strong>Lý do đóng/từ chối:</strong> {selectedDetail.close_reason}
                  </p>
                ) : null}

                {selectedDetail.agreement ? (
                  <div className="farm-alert farm-alert--success">
                    <div>
                      <strong>Thỏa thuận đã chốt (V{selectedDetail.agreement.version_no}):</strong>{' '}
                      {formatAdminVnd(selectedDetail.agreement.unit_price)}/kg ×{' '}
                      {formatQuantityKg(selectedDetail.agreement.quantity_kg)} · Tạm tính:{' '}
                      <strong>{formatAdminVnd(selectedDetail.agreement.estimated_total_vnd)}</strong>
                    </div>
                  </div>
                ) : null}

                <div className="farm-stack">
                  <h3 className="farm-field__label">Các phiên bản báo giá</h3>
                  {(selectedDetail.quotations || []).length === 0 ? (
                    <p className="farm-muted">Chưa có phiên bản báo giá nào được gửi.</p>
                  ) : (
                    <ul className="admin-timeline">
                      {selectedDetail.quotations.map((q) => {
                        const qMeta = ADMIN_QUOTATION_STATUS_META[q.status] || {
                          label: q.status,
                          tone: 'neutral',
                          icon: 'fileQuestion',
                        }
                        return (
                          <li key={q.id} className="admin-timeline__item">
                            <div className="farm-card__header">
                              <strong>
                                V{q.version_no} · {q.proposer_side === 'seller' ? 'Hộ nuôi' : 'Thương lái'}
                                {q.proposer_display_name ? ` (${q.proposer_display_name})` : ''}
                              </strong>
                              <StatusBadge label={qMeta.label} tone={qMeta.tone} icon={qMeta.icon} />
                            </div>
                            <p>
                              <span className="admin-price">{formatAdminVnd(q.unit_price)}/kg</span> ·{' '}
                              <strong>{formatQuantityKg(q.quantity_kg)}</strong> · {formatAdminDateTime(q.created_at)}
                            </p>
                            {q.delivery_terms ? (
                              <p className="farm-muted">Giao nhận: {q.delivery_terms}</p>
                            ) : null}
                            {q.payment_terms ? (
                              <p className="farm-muted">Thanh toán ngoại tuyến: {q.payment_terms}</p>
                            ) : null}
                            {q.delivery_date ? (
                              <p className="farm-muted">Ngày giao dự kiến: {q.delivery_date}</p>
                            ) : null}
                            {q.note ? <p className="farm-muted">Ghi chú: {q.note}</p> : null}
                            {q.reject_reason ? (
                              <p className="farm-error-text">Lý do từ chối: {q.reject_reason}</p>
                            ) : null}
                          </li>
                        )
                      })}
                    </ul>
                  )}
                </div>

                {Array.isArray(selectedDetail.timeline) && selectedDetail.timeline.length > 0 ? (
                  <div className="farm-stack">
                    <h3 className="farm-field__label">Dòng thời gian sự kiện</h3>
                    <ul className="admin-timeline">
                      {selectedDetail.timeline.map((evt, idx) => (
                        <li key={`${evt.event}-${idx}`} className="admin-timeline__item">
                          <div>
                            <strong>{evt.summary}</strong>
                          </div>
                          <span className="farm-muted">{formatAdminDateTime(evt.occurred_at)}</span>
                        </li>
                      ))}
                    </ul>
                  </div>
                ) : null}
              </div>
            ) : null}
          </div>
        </div>
      ) : null}
    </AdminWorkspaceLayout>
  )
}

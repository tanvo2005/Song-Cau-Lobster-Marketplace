import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { CheckCircle2, RefreshCw } from 'lucide-react'
import { FarmerWorkspaceLayout } from '../../farm/components/FarmerWorkspaceLayout'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { fetchRfqs } from '../api/rfqApi'
import {
  FARMER_RFQ_TABS,
  RFQ_STATUS_META,
  formatRfqDateTime,
  formatVnd,
} from '../constants/rfqConstants'
import { QuotationFormModal } from '../components/QuotationFormModal'
import '../rfq.css'
import '../../admin/admin.css'

export function FarmerRfqListPage() {
  const [activeTabId, setActiveTabId] = useState('my_turn')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [isLoading, setIsLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')
  const [feedback, setFeedback] = useState('')
  const [quotingRfq, setQuotingRfq] = useState(null)

  const activeTab = FARMER_RFQ_TABS.find((t) => t.id === activeTabId) || FARMER_RFQ_TABS[0]

  const loadRfqs = useCallback(async () => {
    setIsLoading(true)
    setErrorMessage('')
    try {
      const result = await fetchRfqs({
        status: activeTab.value || undefined,
        page,
        per_page: 20,
      })
      setItems(result.items)
      setMeta(result.meta)
    } catch (err) {
      setErrorMessage(err?.message || 'Không thể tải hộp yêu cầu báo giá.')
    } finally {
      setIsLoading(false)
    }
  }, [activeTab.value, page])

  useEffect(() => {
    loadRfqs()
  }, [loadRfqs])

  const handleSelectTab = (tabId) => {
    setActiveTabId(tabId)
    setPage(1)
    setFeedback('')
  }

  const handleQuotationSuccess = () => {
    setQuotingRfq(null)
    setFeedback('Đã gửi báo giá đầu tiên (V1) cho thương lái thành công.')
    loadRfqs()
  }

  return (
    <FarmerWorkspaceLayout
      activeNavId="rfqs"
      pageTitle="Hộp yêu cầu báo giá (RFQ)"
      pageSubtitle="Tiếp nhận yêu cầu thu mua từ thương lái, gửi báo giá đầu tiên và theo dõi lượt thương lượng."
      breadcrumbLabel="Yêu cầu báo giá (RFQ)"
    >
      <div className="farm-stack">
        {feedback ? (
          <div className="farm-alert--success" role="status" aria-live="polite">
            <CheckCircle2 size={18} aria-hidden="true" focusable="false" />
            <span>{feedback}</span>
          </div>
        ) : null}

        <div className="rfq-tabs-scroll" role="tablist" aria-label="Lọc trạng thái hộp RFQ hộ nuôi">
          {FARMER_RFQ_TABS.map((tab) => {
            const isActive = tab.id === activeTabId
            return (
              <button
                key={tab.id}
                type="button"
                role="tab"
                aria-selected={isActive}
                className={`farm-btn farm-btn--compact ${isActive ? 'farm-btn--primary' : 'farm-btn--secondary'}`}
                onClick={() => handleSelectTab(tab.id)}
              >
                {tab.label}
              </button>
            )
          })}
        </div>

        {isLoading ? (
          <div className="farm-card" role="status" aria-live="polite">
            <p className="farm-muted">Đang tải hộp yêu cầu báo giá...</p>
          </div>
        ) : errorMessage ? (
          <div className="farm-card farm-stack" role="alert">
            <p className="farm-error-text">{errorMessage}</p>
            <div>
              <button type="button" className="farm-btn farm-btn--secondary" onClick={loadRfqs}>
                <RefreshCw size={16} aria-hidden="true" focusable="false" />
                <span>Thử lại</span>
              </button>
            </div>
          </div>
        ) : items.length === 0 ? (
          <div className="farm-card">
            <p className="farm-muted">Chưa có yêu cầu báo giá nào trong mục này.</p>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã RFQ</th>
                    <th>Thương lái</th>
                    <th>Nguồn cung & SL cần</th>
                    <th>Ngày cần & Hạn</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((rfq) => {
                    const statusKey = rfq.display_status || rfq.status
                    const statusMeta = RFQ_STATUS_META[statusKey] || RFQ_STATUS_META.sent
                    const canSendV1 = rfq.status === 'sent' && !rfq.is_expired

                    return (
                      <tr key={rfq.id}>
                        <td>
                          <strong>{rfq.code}</strong>
                          {rfq.turn === 'seller' ? (
                            <div className="farm-muted">Cần bạn phản hồi</div>
                          ) : null}
                        </td>
                        <td>
                          <strong>{rfq.counterparty?.full_name || 'Thương lái'}</strong>
                          {rfq.counterparty?.business_name ? (
                            <div className="farm-muted">{rfq.counterparty.business_name}</div>
                          ) : null}
                        </td>
                        <td>
                          <strong>{rfq.listing?.title || rfq.species?.name || 'Nguồn cung'}</strong>
                          <div className="farm-muted">
                            {formatQuantityKg(rfq.requested_quantity_kg)}
                            {rfq.target_unit_price
                              ? ` · Giá mong muốn: ${formatVnd(rfq.target_unit_price)}/kg`
                              : ''}
                          </div>
                        </td>
                        <td>
                          <div>Cần hàng: {rfq.needed_by_date || '—'}</div>
                          <div className="farm-muted">Hạn: {formatRfqDateTime(rfq.deadline_at)}</div>
                        </td>
                        <td>
                          <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                        </td>
                        <td>
                          <div className="farm-actions">
                            {canSendV1 ? (
                              <button
                                type="button"
                                className="farm-btn farm-btn--primary farm-btn--compact"
                                onClick={() => setQuotingRfq(rfq)}
                              >
                                Gửi báo giá
                              </button>
                            ) : null}
                            <Link
                              className="farm-btn farm-btn--secondary farm-btn--compact"
                              to={`/ho-nuoi/rfq/${rfq.id}`}
                            >
                              Xem chi tiết
                            </Link>
                          </div>
                        </td>
                      </tr>
                    )
                  })}
                </tbody>
              </table>
            </div>

            <div className="farm-mobile-cards">
              {items.map((rfq) => {
                const statusKey = rfq.display_status || rfq.status
                const statusMeta = RFQ_STATUS_META[statusKey] || RFQ_STATUS_META.sent
                const canSendV1 = rfq.status === 'sent' && !rfq.is_expired

                return (
                  <article key={rfq.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <strong>{rfq.code}</strong>
                      <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                    </div>
                    <p>
                      <strong>{rfq.counterparty?.full_name || 'Thương lái'}</strong>
                      {rfq.counterparty?.business_name ? ` (${rfq.counterparty.business_name})` : ''}
                    </p>
                    <p className="farm-muted">
                      {rfq.listing?.title || rfq.species?.name} · {formatQuantityKg(rfq.requested_quantity_kg)}
                    </p>
                    <p className="farm-muted">
                      Cần hàng: {rfq.needed_by_date || '—'} · Hạn: {formatRfqDateTime(rfq.deadline_at)}
                    </p>
                    <div className="farm-actions">
                      {canSendV1 ? (
                        <button
                          type="button"
                          className="farm-btn farm-btn--primary farm-btn--compact"
                          onClick={() => setQuotingRfq(rfq)}
                        >
                          Gửi báo giá
                        </button>
                      ) : null}
                      <Link
                        className="farm-btn farm-btn--secondary farm-btn--compact"
                        to={`/ho-nuoi/rfq/${rfq.id}`}
                      >
                        Xem chi tiết
                      </Link>
                    </div>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination" role="navigation" aria-label="Phân trang hộp RFQ hộ nuôi">
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page <= 1}
                  onClick={() => setPage((p) => Math.max(1, p - 1))}
                >
                  Trang trước
                </button>
                <span className="farm-muted">
                  Trang {meta.current_page} / {meta.last_page} ({meta.total} RFQ)
                </span>
                <button
                  type="button"
                  className="farm-btn farm-btn--secondary farm-btn--compact"
                  disabled={page >= meta.last_page}
                  onClick={() => setPage((p) => Math.min(meta.last_page, p + 1))}
                >
                  Trang sau
                </button>
              </div>
            ) : null}
          </>
        )}
      </div>

      <QuotationFormModal
        isOpen={Boolean(quotingRfq)}
        mode="initial"
        rfq={quotingRfq}
        onClose={() => setQuotingRfq(null)}
        onSuccess={handleQuotationSuccess}
      />
    </FarmerWorkspaceLayout>
  )
}

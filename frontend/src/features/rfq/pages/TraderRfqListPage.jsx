import { useCallback, useEffect, useState } from 'react'
import { Link } from 'react-router-dom'
import { RefreshCw } from 'lucide-react'
import { TraderWorkspaceLayout } from '../../trader'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { fetchRfqs } from '../api/rfqApi'
import {
  RFQ_STATUS_META,
  TRADER_RFQ_TABS,
  formatRfqDateTime,
  formatVnd,
} from '../constants/rfqConstants'
import '../rfq.css'
import '../../admin/admin.css'

export function TraderRfqListPage() {
  const [activeTabId, setActiveTabId] = useState('all')
  const [page, setPage] = useState(1)
  const [items, setItems] = useState([])
  const [meta, setMeta] = useState({ current_page: 1, last_page: 1, per_page: 20, total: 0 })
  const [isLoading, setIsLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  const activeTab = TRADER_RFQ_TABS.find((t) => t.id === activeTabId) || TRADER_RFQ_TABS[0]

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
      setErrorMessage(err?.message || 'Không thể tải danh sách yêu cầu báo giá.')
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
  }

  return (
    <TraderWorkspaceLayout
      activeNavId="rfqs"
      pageTitle="Yêu cầu báo giá của tôi (RFQ)"
      pageSubtitle="Theo dõi các yêu cầu báo giá B2B đã gửi, phản hồi lượt thương lượng và xem thỏa thuận đã chốt."
      breadcrumbLabel="Yêu cầu báo giá (RFQ)"
      headerAction={
        <Link className="farm-btn farm-btn--primary farm-btn--compact" to="/nguon-cung">
          Khám phá nguồn cung
        </Link>
      }
    >
      <div className="farm-stack">
        <div className="rfq-tabs-scroll" role="tablist" aria-label="Lọc trạng thái RFQ thương lái">
          {TRADER_RFQ_TABS.map((tab) => {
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
            <p className="farm-muted">Đang tải danh sách yêu cầu báo giá...</p>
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
          <div className="farm-card farm-stack">
            <p className="farm-muted">Chưa có yêu cầu báo giá nào trong mục này.</p>
            <div>
              <Link className="farm-btn farm-btn--secondary" to="/nguon-cung">
                Khám phá nguồn cung
              </Link>
            </div>
          </div>
        ) : (
          <>
            <div className="farm-table-wrap">
              <table className="farm-table">
                <thead>
                  <tr>
                    <th>Mã RFQ</th>
                    <th>Nguồn cung & Hộ nuôi</th>
                    <th>Số lượng yêu cầu</th>
                    <th>Báo giá mới nhất</th>
                    <th>Hạn hiệu lực</th>
                    <th>Trạng thái</th>
                    <th>Thao tác</th>
                  </tr>
                </thead>
                <tbody>
                  {items.map((rfq) => {
                    const statusKey = rfq.display_status || rfq.status
                    const statusMeta = RFQ_STATUS_META[statusKey] || RFQ_STATUS_META.sent
                    return (
                      <tr key={rfq.id}>
                        <td>
                          <strong>{rfq.code}</strong>
                          {rfq.turn === 'buyer' ? (
                            <div className="farm-muted">Đến lượt bạn</div>
                          ) : null}
                        </td>
                        <td>
                          <strong>{rfq.listing?.title || rfq.species?.name || 'Nguồn cung'}</strong>
                          <div className="farm-muted">
                            {rfq.counterparty?.name || 'Hộ nuôi'}
                            {rfq.size_grade?.name ? ` · ${rfq.size_grade.name}` : ''}
                            {rfq.listing?.area?.name ? ` · ${rfq.listing.area.name}` : ''}
                          </div>
                        </td>
                        <td>{formatQuantityKg(rfq.requested_quantity_kg)}</td>
                        <td>
                          {rfq.latest_quotation ? (
                            <div>
                              <span className="rfq-price">
                                {formatVnd(rfq.latest_quotation.unit_price)}/kg
                              </span>
                              <div className="farm-muted">
                                V{rfq.latest_quotation.version_no} · {formatQuantityKg(rfq.latest_quotation.quantity_kg)}
                              </div>
                            </div>
                          ) : (
                            <span className="farm-muted">Chưa có báo giá</span>
                          )}
                        </td>
                        <td>{formatRfqDateTime(rfq.deadline_at)}</td>
                        <td>
                          <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                        </td>
                        <td>
                          <Link
                            className="farm-btn farm-btn--secondary farm-btn--compact"
                            to={`/thuong-lai/rfq/${rfq.id}`}
                          >
                            Xem & thương lượng
                          </Link>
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
                return (
                  <article key={rfq.id} className="farm-card farm-stack">
                    <div className="farm-card__header">
                      <strong>{rfq.code}</strong>
                      <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
                    </div>
                    <p>
                      <strong>{rfq.listing?.title || rfq.species?.name || 'Nguồn cung'}</strong>
                    </p>
                    <p className="farm-muted">
                      Hộ nuôi: {rfq.counterparty?.name || '—'} · SL: {formatQuantityKg(rfq.requested_quantity_kg)}
                    </p>
                    {rfq.latest_quotation ? (
                      <p>
                        Báo giá mới nhất (V{rfq.latest_quotation.version_no}):{' '}
                        <span className="rfq-price">{formatVnd(rfq.latest_quotation.unit_price)}/kg</span>
                      </p>
                    ) : null}
                    <p className="farm-muted">Hạn: {formatRfqDateTime(rfq.deadline_at)}</p>
                    <div>
                      <Link
                        className="farm-btn farm-btn--secondary farm-btn--compact"
                        to={`/thuong-lai/rfq/${rfq.id}`}
                      >
                        Xem & thương lượng
                      </Link>
                    </div>
                  </article>
                )
              })}
            </div>

            {meta.last_page > 1 ? (
              <div className="farm-pagination" role="navigation" aria-label="Phân trang danh sách RFQ">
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
    </TraderWorkspaceLayout>
  )
}

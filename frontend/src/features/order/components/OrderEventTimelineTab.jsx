import { useCallback, useEffect, useState } from 'react'
import { RefreshCw } from 'lucide-react'
import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatRfqDateTime } from '../../rfq/constants/rfqConstants'
import { fetchOrderEvents } from '../api/orderApi'

const DIMENSION_BADGES = {
  order: { label: 'Đơn hàng', tone: 'neutral', icon: 'packageCheck' },
  settlement: { label: 'Đối soát', tone: 'warning', icon: 'shieldCheck' },
  payment: { label: 'Thanh toán', tone: 'success', icon: 'circleDot' },
}

export function OrderEventTimelineTab({ order }) {
  const [dimension, setDimension] = useState('')
  const [events, setEvents] = useState([])
  const [isLoading, setIsLoading] = useState(true)
  const [errorMessage, setErrorMessage] = useState('')

  const loadEvents = useCallback(async () => {
    if (!order?.id) {
      return
    }
    setIsLoading(true)
    setErrorMessage('')
    try {
      const data = await fetchOrderEvents(order.id, dimension)
      setEvents(data)
    } catch (err) {
      setErrorMessage(err?.message || 'Không thể tải lịch sử giao dịch.')
    } finally {
      setIsLoading(false)
    }
  }, [order?.id, dimension])

  useEffect(() => {
    loadEvents()
  }, [loadEvents])

  return (
    <div className="farm-stack">
      <div className="farm-filter-bar">
        <div className="farm-field">
          <label htmlFor="order-events-dimension" className="farm-field__label">
            Lọc nhóm sự kiện
          </label>
          <select
            id="order-events-dimension"
            className="farm-select"
            value={dimension}
            onChange={(e) => setDimension(e.target.value)}
          >
            <option value="">Tất cả sự kiện</option>
            <option value="order">Đơn hàng</option>
            <option value="settlement">Đối soát cân thực tế</option>
            <option value="payment">Thanh toán ngoại tuyến</option>
          </select>
        </div>
      </div>

      {isLoading ? (
        <div className="farm-card" role="status" aria-live="polite">
          <p className="farm-muted">Đang tải dòng thời gian lịch sử giao dịch...</p>
        </div>
      ) : errorMessage ? (
        <div className="farm-card farm-stack" role="alert">
          <p className="farm-error-text">{errorMessage}</p>
          <div>
            <button type="button" className="farm-btn farm-btn--secondary" onClick={loadEvents}>
              <RefreshCw size={16} aria-hidden="true" focusable="false" />
              <span>Thử lại</span>
            </button>
          </div>
        </div>
      ) : events.length === 0 ? (
        <div className="farm-card">
          <p className="farm-muted">Chưa có sự kiện nào trong nhóm đã chọn.</p>
        </div>
      ) : (
        <ol className="admin-timeline" aria-label="Dòng thời gian lịch sử giao dịch">
          {events.map((evt) => {
            const dimMeta = DIMENSION_BADGES[evt.dimension] || DIMENSION_BADGES.order
            return (
              <li key={evt.id} className="admin-timeline__item">
                <div className="farm-card__header">
                  <strong>{evt.label || evt.event_type}</strong>
                  <StatusBadge label={dimMeta.label} tone={dimMeta.tone} icon={dimMeta.icon} />
                </div>
                <p className="farm-muted">
                  {evt.actor?.full_name ? `Thực hiện bởi: ${evt.actor.full_name} · ` : ''}
                  {formatRfqDateTime(evt.created_at)}
                </p>
                {evt.note ? <p className="farm-muted">Ghi chú: {evt.note}</p> : null}
              </li>
            )
          })}
        </ol>
      )}
    </div>
  )
}

import { StatusBadge } from '../../farm/components/StatusBadge'
import {
  ORDER_STATUS_META,
  PAYMENT_STATUS_META,
  SETTLEMENT_STATUS_META,
} from '../constants/orderConstants'

/**
 * Thanh 3 trạng thái độc lập của đơn hàng (BR20, AC15):
 * Đơn hàng | Thanh toán ngoại tuyến | Đối soát.
 */
export function OrderThreeStatusBar({ orderStatus, paymentStatus, settlementStatus }) {
  const ord = ORDER_STATUS_META[orderStatus] || ORDER_STATUS_META.pending_confirmation
  const pay = PAYMENT_STATUS_META[paymentStatus] || PAYMENT_STATUS_META.unpaid
  const set = SETTLEMENT_STATUS_META[settlementStatus] || SETTLEMENT_STATUS_META.not_started

  return (
    <div className="order-status-bar" aria-label="Ba nhóm trạng thái độc lập của đơn hàng">
      <div className="order-status-tile">
        <span className="order-status-tile__label">Đơn hàng</span>
        <div>
          <StatusBadge label={ord.label} tone={ord.tone} icon={ord.icon} />
        </div>
      </div>

      <div className="order-status-tile">
        <span className="order-status-tile__label">Thanh toán ngoại tuyến</span>
        <div>
          <StatusBadge label={pay.label} tone={pay.tone} icon={pay.icon} />
        </div>
      </div>

      <div className="order-status-tile">
        <span className="order-status-tile__label">Đối soát</span>
        <div>
          <StatusBadge label={set.label} tone={set.tone} icon={set.icon} />
        </div>
      </div>
    </div>
  )
}

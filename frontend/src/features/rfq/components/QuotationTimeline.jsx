import { StatusBadge } from '../../farm/components/StatusBadge'
import { formatQuantityKg, parseDecimalToMilli } from '../../supply/constants/supplyConstants'
import {
  QUOTATION_STATUS_META,
  calculateEstimatedVnd,
  formatRfqDateTime,
  formatVnd,
  getProposerSideLabel,
} from '../constants/rfqConstants'

function buildPriceDiffLabel(currentPrice, prevPrice) {
  if (!Number.isFinite(currentPrice) || !Number.isFinite(prevPrice) || currentPrice === prevPrice) {
    return null
  }
  const diff = currentPrice - prevPrice
  const sign = diff > 0 ? '+' : ''
  return `Đơn giá: ${sign}${formatVnd(diff)}/kg`
}

function buildQtyDiffLabel(currentQty, prevQty) {
  const curMilli = parseDecimalToMilli(String(currentQty ?? ''))
  const prevMilli = parseDecimalToMilli(String(prevQty ?? ''))
  if (curMilli === null || prevMilli === null || curMilli === prevMilli) {
    return null
  }
  const diff = curMilli - prevMilli
  const sign = diff > 0n ? '+' : '-'
  const abs = diff < 0n ? -diff : diff
  const intPart = abs / 1000n
  const fracPart = String(abs % 1000n).padStart(3, '0')
  return `Số lượng: ${sign}${intPart}.${fracPart} kg`
}

/**
 * Dòng thời gian bất biến các phiên bản báo giá & đề xuất điều chỉnh (S4-09).
 * Tuyệt đối không có nút sửa/xóa phiên bản đã gửi (BR12, BR13).
 */
export function QuotationTimeline({ quotations = [], isRfqExpired = false }) {
  if (!Array.isArray(quotations) || quotations.length === 0) {
    return (
      <div className="farm-card">
        <p className="farm-muted">Chưa có phiên bản báo giá nào cho yêu cầu này.</p>
      </div>
    )
  }

  return (
    <ol className="rfq-timeline" aria-label="Lịch sử các phiên bản báo giá">
      {quotations.map((q, index) => {
        const prev = index > 0 ? quotations[index - 1] : null
        const statusMeta = QUOTATION_STATUS_META[q.status] || QUOTATION_STATUS_META.sent
        const isLatestActive = q.status === 'sent' && !isRfqExpired && index === quotations.length - 1
        const estimated = calculateEstimatedVnd(q.quantity_kg, q.unit_price)
        const priceDiff = prev ? buildPriceDiffLabel(q.unit_price, prev.unit_price) : null
        const qtyDiff = prev ? buildQtyDiffLabel(q.quantity_kg, prev.quantity_kg) : null

        return (
          <li
            key={q.id}
            className={`rfq-version-card${isLatestActive ? ' rfq-version-card--latest' : ''}`}
          >
            <div className="farm-card__header">
              <div>
                <strong>
                  V{q.version_no} · {getProposerSideLabel(q.proposer_side)}
                  {q.proposed_by?.full_name ? ` (${q.proposed_by.full_name})` : ''}
                </strong>
                <div className="farm-muted">Gửi lúc: {formatRfqDateTime(q.created_at)}</div>
              </div>
              <div className="farm-actions">
                {isLatestActive ? (
                  <span className="rfq-diff-chip">Phiên bản mới nhất · Chờ phản hồi</span>
                ) : null}
                <StatusBadge label={statusMeta.label} tone={statusMeta.tone} icon={statusMeta.icon} />
              </div>
            </div>

            {(priceDiff || qtyDiff) ? (
              <div className="farm-actions">
                {priceDiff ? <span className="rfq-diff-chip">{priceDiff}</span> : null}
                {qtyDiff ? <span className="rfq-diff-chip">{qtyDiff}</span> : null}
              </div>
            ) : null}

            <div className="admin-kv-grid">
              <div>
                <span className="farm-muted">Đơn giá đề xuất</span>
                <div>
                  <span className="rfq-price">{formatVnd(q.unit_price)}/kg</span>
                </div>
              </div>
              <div>
                <span className="farm-muted">Số lượng</span>
                <div>
                  <strong>{formatQuantityKg(q.quantity_kg)}</strong>
                </div>
              </div>
              <div>
                <span className="farm-muted">Tạm tính</span>
                <div>
                  <strong>{estimated ? formatVnd(estimated) : '—'}</strong>
                </div>
              </div>
              <div>
                <span className="farm-muted">Hạn hiệu lực</span>
                <div>
                  <strong>{formatRfqDateTime(q.valid_until)}</strong>
                </div>
              </div>
            </div>

            {q.delivery_terms ? (
              <p className="farm-muted">
                <strong>Giao nhận:</strong> {q.delivery_terms}
              </p>
            ) : null}
            {q.payment_terms ? (
              <p className="farm-muted">
                <strong>Thanh toán ngoại tuyến:</strong> {q.payment_terms}
              </p>
            ) : null}
            {q.delivery_date ? (
              <p className="farm-muted">
                <strong>Ngày giao dự kiến:</strong> {q.delivery_date}
              </p>
            ) : null}
            {q.note ? (
              <p className="farm-muted">
                <strong>Ghi chú:</strong> {q.note}
              </p>
            ) : null}
            {q.reject_reason ? (
              <p className="farm-error-text">Lý do từ chối: {q.reject_reason}</p>
            ) : null}
          </li>
        )
      })}
    </ol>
  )
}

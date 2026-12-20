import { parseDecimalToMilli } from '../../supply/constants/supplyConstants'

export const ORDER_STATUS_META = Object.freeze({
  pending_confirmation: { label: 'Chờ xác nhận', tone: 'warning', icon: 'clock' },
  confirmed: { label: 'Đã xác nhận', tone: 'success', icon: 'checkCircle' },
  in_progress: { label: 'Đang thực hiện', tone: 'warning', icon: 'truck' },
  delivered: { label: 'Đã giao nhận', tone: 'success', icon: 'packageCheck' },
  completed: { label: 'Hoàn tất', tone: 'success', icon: 'badgeCheck' },
  cancelled: { label: 'Đã hủy', tone: 'neutral', icon: 'ban' },
})

export const PAYMENT_STATUS_META = Object.freeze({
  unpaid: { label: 'Chưa thanh toán', tone: 'neutral', icon: 'circleDashed' },
  partial: { label: 'Thanh toán một phần', tone: 'warning', icon: 'circleDot' },
  paid: { label: 'Đã thanh toán', tone: 'success', icon: 'checkCircle' },
  disputed: { label: 'Có tranh chấp', tone: 'danger', icon: 'alertTriangle' },
})

export const SETTLEMENT_STATUS_META = Object.freeze({
  not_started: { label: 'Chưa bắt đầu', tone: 'neutral', icon: 'minusCircle' },
  pending_confirmation: { label: 'Chờ xác nhận', tone: 'warning', icon: 'clock' },
  confirmed: { label: 'Đã xác nhận', tone: 'success', icon: 'shieldCheck' },
  disputed: { label: 'Đang có bất đồng', tone: 'danger', icon: 'alertCircle' },
})

export const ORDER_PAYMENT_ITEM_STATUS_META = Object.freeze({
  declared: { label: 'Đã khai báo', tone: 'warning', icon: 'clock' },
  confirmed: { label: 'Đã xác nhận nhận', tone: 'success', icon: 'checkCircle' },
  disputed: { label: 'Đang tranh chấp', tone: 'danger', icon: 'alertTriangle' },
})

export const ORDER_STEPPER_STEPS = Object.freeze([
  { key: 'pending_confirmation', label: 'Chờ xác nhận' },
  { key: 'confirmed', label: 'Đã xác nhận' },
  { key: 'in_progress', label: 'Đang thực hiện' },
  { key: 'delivered', label: 'Đã giao nhận' },
  { key: 'completed', label: 'Hoàn tất' },
])

export const OFFLINE_PAYMENT_METHODS = Object.freeze([
  { value: 'cash', label: 'Tiền mặt' },
  { value: 'bank_transfer', label: 'Chuyển khoản ngân hàng (ngoài hệ thống)' },
  { value: 'other', label: 'Khác' },
])

export const OFFLINE_PAYMENT_METHOD_LABELS = Object.freeze({
  cash: 'Tiền mặt',
  bank_transfer: 'Chuyển khoản ngân hàng (ngoài hệ thống)',
  other: 'Khác',
})

export const OFFLINE_PAYMENT_NOTICE =
  'Thanh toán được thực hiện trực tiếp bên ngoài hệ thống (tiền mặt hoặc chuyển khoản trực tiếp). SC-Lobster chỉ ghi nhận thông tin do hai bên khai báo/xác nhận, không xử lý giao dịch tiền và không lưu số thẻ hay tài khoản ngân hàng.'

/**
 * Tính chính xác ROUND(actual_weight_kg * final_unit_price, 0) + adjustment_amount bằng BigInt.
 */
export function calculateSettlementFinalVnd(weightRaw, unitPriceRaw, adjustmentRaw = '0') {
  const milli = parseDecimalToMilli(String(weightRaw ?? '').trim())
  if (milli === null || milli <= 0n) {
    return null
  }
  const priceStr = String(unitPriceRaw ?? '').trim()
  if (!/^\d+$/.test(priceStr)) {
    return null
  }
  const price = BigInt(priceStr)
  if (price <= 0n) {
    return null
  }
  const adjStr = String(adjustmentRaw ?? '0').trim() || '0'
  if (!/^-?\d+$/.test(adjStr)) {
    return null
  }
  const adj = BigInt(adjStr)
  const base = (milli * price + 500n) / 1000n
  return (base + adj).toString()
}

export function formatWeightDiffKg(actualRaw, agreedRaw) {
  const actual = parseDecimalToMilli(String(actualRaw ?? '').trim())
  const agreed = parseDecimalToMilli(String(agreedRaw ?? '').trim())
  if (actual === null || agreed === null) {
    return '—'
  }
  const diff = actual - agreed
  const sign = diff > 0n ? '+' : diff < 0n ? '-' : ''
  const abs = diff < 0n ? -diff : diff
  return `${sign}${abs / 1000n}.${String(abs % 1000n).padStart(3, '0')}\u00A0kg`
}

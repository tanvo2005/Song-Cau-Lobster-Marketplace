import { formatQuantityKg, parseDecimalToMilli, parseQuantityInput } from '../../../lib/quantityFormat'
import { ISO_DATE_REGEX } from '../../supply/constants/supplyConstants'

/**
 * Thông báo minh bạch bắt buộc theo ADR-0006 §19.5 (Q-S4-13).
 * Hiển thị tập trung dưới ô ghi chú của mọi biểu mẫu RFQ / báo giá / đề xuất điều chỉnh.
 */
export const RFQ_TRANSPARENCY_NOTICE =
  'Quản trị viên SC-Lobster có thể xem nội dung trao đổi này để hỗ trợ và giải quyết tranh chấp. Không nhập số tài khoản ngân hàng, số thẻ hay số điện thoại.'

export const RFQ_LIMITS = Object.freeze({
  NOTE_MAX: 1000,
  TERMS_MAX: 500,
  REASON_MIN: 5,
  REASON_MAX: 500,
  MAX_PRICE: 999999999999999,
})

export const RFQ_STATUS_META = Object.freeze({
  new: { label: 'Mới tạo', tone: 'neutral', icon: 'filePlus' },
  sent: { label: 'Đã gửi', tone: 'warning', icon: 'send' },
  responding: { label: 'Đang phản hồi', tone: 'warning', icon: 'messageSquare' },
  quoted: { label: 'Đã có báo giá', tone: 'warning', icon: 'fileSpreadsheet' },
  accepted: { label: 'Đã chấp nhận', tone: 'success', icon: 'checkCircle' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'xCircle' },
  expired: { label: 'Hết hạn', tone: 'neutral', icon: 'timerOff' },
  cancelled: { label: 'Đã hủy', tone: 'neutral', icon: 'ban' },
})

export const QUOTATION_STATUS_META = Object.freeze({
  sent: { label: 'Đã gửi', tone: 'warning', icon: 'send' },
  countered: { label: 'Đã đề xuất lại', tone: 'neutral', icon: 'messageSquare' },
  accepted: { label: 'Đã chấp nhận', tone: 'success', icon: 'checkCircle' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'xCircle' },
  expired: { label: 'Hết hạn', tone: 'neutral', icon: 'timerOff' },
  withdrawn: { label: 'Đã rút', tone: 'neutral', icon: 'ban' },
})

export const TRADER_RFQ_TABS = Object.freeze([
  { id: 'all', value: '', label: 'Tất cả' },
  { id: 'my_turn', value: 'quoted', label: 'Đến lượt bạn' },
  { id: 'waiting_seller', value: 'sent,responding', label: 'Chờ hộ nuôi phản hồi' },
  { id: 'accepted', value: 'accepted', label: 'Đã chấp nhận' },
  { id: 'closed', value: 'rejected,expired,cancelled', label: 'Kết thúc khác' },
])

export const FARMER_RFQ_TABS = Object.freeze([
  { id: 'my_turn', value: 'sent,responding', label: 'Cần bạn phản hồi' },
  { id: 'all', value: '', label: 'Tất cả' },
  { id: 'waiting_buyer', value: 'quoted', label: 'Chờ thương lái' },
  { id: 'accepted', value: 'accepted', label: 'Đã chấp nhận' },
  { id: 'closed', value: 'rejected,expired,cancelled', label: 'Kết thúc khác' },
])

export function getTodayIsoLocal() {
  const now = new Date()
  const y = now.getFullYear()
  const m = String(now.getMonth() + 1).padStart(2, '0')
  const d = String(now.getDate()).padStart(2, '0')
  return `${y}-${m}-${d}`
}

/**
 * Tính tạm tính VNĐ khớp VndMoney::calculateRoundedTotal bằng BigInt (không dùng float).
 * ROUND(quantity_kg * unit_price, 0) half-away-from-zero.
 * @param {string} quantityRaw
 * @param {string | number} unitPriceRaw
 * @returns {string | null}
 */
export function calculateEstimatedVnd(quantityRaw, unitPriceRaw) {
  const milli = parseDecimalToMilli(String(quantityRaw ?? '').trim())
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
  const rounded = (milli * price + 500n) / 1000n
  return rounded.toString()
}

export function formatVnd(value) {
  if (value === null || value === undefined || value === '') {
    return '—'
  }
  const str = String(value).trim()
  if (/^-?\d+$/.test(str)) {
    const isNeg = str.startsWith('-')
    const digits = isNeg ? str.slice(1) : str
    const grouped = digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
    return `${isNeg ? '-' : ''}${grouped}\u00A0đ`
  }
  const num = Number(str)
  if (!Number.isFinite(num)) {
    return '—'
  }
  return `${Math.trunc(num).toLocaleString('vi-VN')}\u00A0đ`
}

export function formatRfqDateTime(value) {
  if (!value) {
    return '—'
  }
  const date = new Date(value)
  if (Number.isNaN(date.getTime())) {
    return String(value)
  }
  return date.toLocaleString('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  })
}

export function validateCreateRfqForm(values) {
  const errors = {}
  const qtyTrim = String(values.requested_quantity_kg ?? '').trim()
  const qtyParsed = parseQuantityInput(qtyTrim)

  if (!qtyTrim) {
    errors.requested_quantity_kg = 'Vui lòng nhập số lượng cần mua (kg).'
  } else if (!qtyParsed.ok) {
    errors.requested_quantity_kg =
      qtyParsed.reason === 'thousands_separator' || qtyParsed.reason === 'too_many_decimals'
        ? qtyParsed.message
        : 'Số lượng cần mua phải là số dương hợp lệ (tối đa 3 chữ số thập phân).'
  }

  const priceTrim = String(values.target_unit_price ?? '').trim()
  if (priceTrim) {
    if (!/^\d+$/.test(priceTrim) || Number(priceTrim) <= 0 || Number(priceTrim) > RFQ_LIMITS.MAX_PRICE) {
      errors.target_unit_price = 'Đơn giá mong muốn phải là số nguyên dương (VNĐ/kg).'
    }
  }

  const dateTrim = String(values.needed_by_date ?? '').trim()
  if (dateTrim) {
    if (!ISO_DATE_REGEX.test(dateTrim)) {
      errors.needed_by_date = 'Ngày dự kiến cần hàng không đúng định dạng YYYY-MM-DD.'
    } else if (dateTrim < getTodayIsoLocal()) {
      errors.needed_by_date = 'Ngày dự kiến cần hàng không được nhỏ hơn ngày hôm nay.'
    }
  }

  const noteTrim = String(values.note ?? '').trim()
  if (noteTrim.length > RFQ_LIMITS.NOTE_MAX) {
    errors.note = `Ghi chú không được vượt quá ${RFQ_LIMITS.NOTE_MAX} ký tự.`
  }

  return errors
}

export function validateQuotationForm(values, maxAvailableKg = null) {
  const errors = {}
  const priceTrim = String(values.unit_price ?? '').trim()
  if (!priceTrim) {
    errors.unit_price = 'Vui lòng nhập đơn giá đề xuất (VNĐ/kg).'
  } else if (!/^\d+$/.test(priceTrim) || Number(priceTrim) <= 0 || Number(priceTrim) > RFQ_LIMITS.MAX_PRICE) {
    errors.unit_price = 'Đơn giá đề xuất phải là số nguyên dương (VNĐ/kg).'
  }

  const qtyTrim = String(values.quantity_kg ?? '').trim()
  const qtyParsed = parseQuantityInput(qtyTrim)
  if (!qtyTrim) {
    errors.quantity_kg = 'Vui lòng nhập số lượng (kg).'
  } else if (!qtyParsed.ok) {
    errors.quantity_kg =
      qtyParsed.reason === 'thousands_separator' || qtyParsed.reason === 'too_many_decimals'
        ? qtyParsed.message
        : 'Số lượng phải là số dương hợp lệ (tối đa 3 chữ số thập phân).'
  } else if (maxAvailableKg !== null && maxAvailableKg !== undefined) {
    const maxMilli = parseDecimalToMilli(String(maxAvailableKg))
    if (maxMilli !== null && qtyParsed.milli > maxMilli) {
      errors.quantity_kg = `Số lượng không được vượt lượng còn lại của tin đăng (${formatQuantityKg(maxAvailableKg)}).`
    }
  }

  const deliveryTerms = String(values.delivery_terms ?? '').trim()
  if (deliveryTerms.length > RFQ_LIMITS.TERMS_MAX) {
    errors.delivery_terms = `Điều kiện giao nhận tối đa ${RFQ_LIMITS.TERMS_MAX} ký tự.`
  }

  const paymentTerms = String(values.payment_terms ?? '').trim()
  if (paymentTerms.length > RFQ_LIMITS.TERMS_MAX) {
    errors.payment_terms = `Điều kiện thanh toán tối đa ${RFQ_LIMITS.TERMS_MAX} ký tự.`
  }

  const deliveryDate = String(values.delivery_date ?? '').trim()
  if (deliveryDate) {
    if (!ISO_DATE_REGEX.test(deliveryDate)) {
      errors.delivery_date = 'Ngày giao dự kiến không đúng định dạng YYYY-MM-DD.'
    } else if (deliveryDate < getTodayIsoLocal()) {
      errors.delivery_date = 'Ngày giao dự kiến không được nhỏ hơn ngày hôm nay.'
    }
  }

  const noteTrim = String(values.note ?? '').trim()
  if (noteTrim.length > RFQ_LIMITS.NOTE_MAX) {
    errors.note = `Ghi chú không được vượt quá ${RFQ_LIMITS.NOTE_MAX} ký tự.`
  }

  return errors
}

export function getProposerSideLabel(side) {
  return side === 'seller' ? 'Hộ nuôi' : 'Thương lái'
}

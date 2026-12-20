export const CUSTOMER_SIDEBAR_ITEMS = Object.freeze([
  { id: 'overview', label: 'Tổng quan', to: '/khach-hang', icon: 'dashboard' },
  { id: 'explore', label: 'Khám phá nguồn cung', to: '/nguon-cung', icon: 'compass' },
  { id: 'requests', label: 'Yêu cầu mua của tôi', to: '/khach-hang/yeu-cau-mua', icon: 'shoppingBag' },
  { id: 'profile', label: 'Hồ sơ cá nhân', to: '/ho-so', icon: 'user' },
])

export const B2C_STATUS_TABS = Object.freeze([
  { id: '', label: 'Tất cả' },
  { id: 'new', label: 'Mới gửi' },
  { id: 'viewed', label: 'Đã xem' },
  { id: 'responded', label: 'Đã phản hồi' },
  { id: 'closed', label: 'Đã đóng' },
  { id: 'cancelled', label: 'Đã hủy' },
])

export const B2C_STATUS_META = Object.freeze({
  new: { label: 'Mới gửi', tone: 'warning', icon: 'clock' },
  viewed: { label: 'Đã xem', tone: 'neutral', icon: 'eye' },
  responded: { label: 'Đã phản hồi', tone: 'success', icon: 'messageSquare' },
  closed: { label: 'Đã đóng', tone: 'neutral', icon: 'archive' },
  cancelled: { label: 'Đã hủy', tone: 'neutral', icon: 'ban' },
})

export const VN_PHONE_REGEX = /^(?:0\d{9,10}|\+84\d{9,10})$/
export const DECIMAL_QTY_REGEX = /^\d{1,9}(?:\.\d{1,3})?$/

export function formatB2cDateTime(isoString) {
  if (!isoString) {
    return '—'
  }
  const d = new Date(isoString)
  if (Number.isNaN(d.getTime())) {
    return String(isoString)
  }
  return new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d)
}

export function formatB2cVnd(value) {
  if (value === null || value === undefined || value === '') {
    return 'Liên hệ báo giá'
  }
  const num = Number(value)
  if (!Number.isFinite(num)) {
    return String(value)
  }
  return `${new Intl.NumberFormat('vi-VN').format(num)} đ/kg`
}

export const ADMIN_SIDEBAR_ITEMS = Object.freeze([
  {
    id: 'dashboard',
    label: 'Tổng quan',
    to: '/admin',
    icon: 'dashboard',
  },
  {
    id: 'verification',
    label: 'Duyệt xác minh',
    to: '/admin/xac-minh',
    icon: 'shield',
  },
  {
    id: 'moderation',
    label: 'Kiểm duyệt tin',
    to: '/admin/kiem-duyet-tin',
    icon: 'package',
  },
  {
    id: 'transactions',
    label: 'Giám sát giao dịch',
    to: '/admin/giao-dich',
    icon: 'fileText',
  },
  {
    id: 'users',
    label: 'Người dùng',
    to: '/admin/nguoi-dung',
    icon: 'users',
  },
  {
    id: 'catalog',
    label: 'Danh mục',
    to: '/admin/danh-muc',
    icon: 'layers',
  },
])

export const VERIFICATION_QUEUE_TABS = Object.freeze([
  { id: 'pending', label: 'Chờ duyệt' },
  { id: 'approved', label: 'Đã duyệt' },
  { id: 'rejected', label: 'Bị từ chối' },
  { id: 'all', label: 'Tất cả' },
])

export const VERIFICATION_REQUEST_STATUS_META = Object.freeze({
  pending: { label: 'Chờ duyệt', tone: 'warning', icon: 'clock' },
  approved: { label: 'Đã duyệt', tone: 'success', icon: 'shieldCheck' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'alertCircle' },
})

export const VERIFICATION_DOC_TYPE_LABELS = Object.freeze({
  id_card: 'CCCD / Giấy tờ tùy thân',
  license: 'Giấy phép / Chứng nhận nuôi trồng',
  raft_photo: 'Ảnh chụp bè nuôi thực tế',
  other: 'Tài liệu bổ sung khác',
})

export function formatAdminDateTime(isoString) {
  if (!isoString) {
    return '—'
  }
  const date = new Date(isoString)
  if (Number.isNaN(date.getTime())) {
    return String(isoString)
  }
  return new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
  }).format(date)
}

export function formatFileSize(bytes) {
  if (typeof bytes !== 'number' || Number.isNaN(bytes) || bytes < 0) {
    return '—'
  }
  if (bytes < 1024) {
    return `${bytes} B`
  }
  if (bytes < 1024 * 1024) {
    return `${(bytes / 1024).toFixed(1)} KB`
  }
  return `${(bytes / (1024 * 1024)).toFixed(2)} MB`
}

export const LISTING_MODERATION_TABS = Object.freeze([
  { id: 'pending_review', label: 'Chờ duyệt' },
  { id: 'open', label: 'Đang mở' },
  { id: 'sold_out', label: 'Tạm hết' },
  { id: 'rejected', label: 'Bị từ chối' },
  { id: 'hidden', label: 'Bị ẩn' },
  { id: 'closed', label: 'Đã đóng' },
  { id: 'all', label: 'Tất cả' },
])

export const ADMIN_LISTING_STATUS_META = Object.freeze({
  draft: { label: 'Bản nháp', tone: 'neutral', icon: 'fileEdit' },
  pending_review: { label: 'Chờ duyệt', tone: 'warning', icon: 'clock' },
  open: { label: 'Đang mở', tone: 'success', icon: 'checkCircle' },
  sold_out: { label: 'Tạm hết', tone: 'warning', icon: 'pauseCircle' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'alertCircle' },
  hidden: { label: 'Bị ẩn', tone: 'danger', icon: 'eyeOff' },
  closed: { label: 'Đã đóng', tone: 'neutral', icon: 'archive' },
})

export const LISTING_REVIEW_ACTION_LABELS = Object.freeze({
  approve: 'Phê duyệt tin',
  reject: 'Từ chối tin',
  hide: 'Ẩn tin',
  unhide: 'Gỡ ẩn tin',
})

export function formatAdminVnd(value) {
  if (value === null || value === undefined || value === '') {
    return 'Thỏa thuận'
  }
  const num = Number(value)
  if (!Number.isFinite(num)) {
    return String(value)
  }
  return `${new Intl.NumberFormat('vi-VN').format(num)} đ`
}

export const ADMIN_RFQ_STATUS_META = Object.freeze({
  new: { label: 'Mới tạo', tone: 'neutral', icon: 'filePlus' },
  sent: { label: 'Đã gửi', tone: 'warning', icon: 'send' },
  responding: { label: 'Đang phản hồi', tone: 'warning', icon: 'messageSquare' },
  quoted: { label: 'Đã có báo giá', tone: 'warning', icon: 'fileSpreadsheet' },
  accepted: { label: 'Đã chấp nhận', tone: 'success', icon: 'checkCircle' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'xCircle' },
  expired: { label: 'Hết hạn', tone: 'neutral', icon: 'timerOff' },
  cancelled: { label: 'Đã hủy', tone: 'neutral', icon: 'ban' },
})

export const ADMIN_QUOTATION_STATUS_META = Object.freeze({
  sent: { label: 'Đã gửi', tone: 'warning', icon: 'send' },
  countered: { label: 'Đã đề xuất lại', tone: 'neutral', icon: 'messageSquare' },
  accepted: { label: 'Đã chấp nhận', tone: 'success', icon: 'checkCircle' },
  rejected: { label: 'Bị từ chối', tone: 'danger', icon: 'xCircle' },
  expired: { label: 'Hết hạn', tone: 'neutral', icon: 'timerOff' },
  withdrawn: { label: 'Đã rút', tone: 'neutral', icon: 'ban' },
})

export const ADMIN_USER_STATUS_META = Object.freeze({
  active: { label: 'Đang hoạt động', tone: 'success', icon: 'checkCircle' },
  pending: { label: 'Chờ kích hoạt', tone: 'warning', icon: 'clock' },
  locked: { label: 'Đã bị khóa', tone: 'danger', icon: 'lock' },
})

export const ADMIN_ORDER_STATUS_META = Object.freeze({
  pending_confirmation: { label: 'Chờ hộ nuôi xác nhận', tone: 'warning', icon: 'clock' },
  confirmed: { label: 'Đã xác nhận đơn', tone: 'neutral', icon: 'checkCircle' },
  in_progress: { label: 'Đang thu hoạch / thực hiện', tone: 'warning', icon: 'truck' },
  delivered: { label: 'Đã giao nhận thực tế', tone: 'mint', icon: 'packageCheck' },
  completed: { label: 'Hoàn tất', tone: 'success', icon: 'badgeCheck' },
  cancelled: { label: 'Đã hủy', tone: 'danger', icon: 'ban' },
})

export const ADMIN_PAYMENT_STATUS_META = Object.freeze({
  unpaid: { label: 'Chưa thanh toán', tone: 'neutral', icon: 'circleDashed' },
  partial: { label: 'Thanh toán một phần', tone: 'warning', icon: 'circleDot' },
  paid: { label: 'Đã thanh toán đủ', tone: 'success', icon: 'checkCircle' },
  disputed: { label: 'Đang tranh chấp TT', tone: 'danger', icon: 'alertTriangle' },
})

export const ADMIN_SETTLEMENT_STATUS_META = Object.freeze({
  not_started: { label: 'Chưa đối soát', tone: 'neutral', icon: 'minusCircle' },
  pending_confirmation: { label: 'Chờ 2 bên xác nhận', tone: 'warning', icon: 'clock' },
  confirmed: { label: 'Đã thống nhất đối soát', tone: 'success', icon: 'shieldCheck' },
  disputed: { label: 'Bất đồng đối soát', tone: 'danger', icon: 'alertCircle' },
})

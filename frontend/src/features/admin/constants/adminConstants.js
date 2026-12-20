export const ADMIN_SIDEBAR_ITEMS = Object.freeze([
  {
    id: 'dashboard',
    label: 'Tổng quan',
    to: '/quan-tri',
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
    upcoming: true,
  },
  {
    id: 'transactions',
    label: 'Giám sát giao dịch',
    to: '/admin/giao-dich',
    icon: 'fileText',
    upcoming: true,
  },
  {
    id: 'users',
    label: 'Người dùng',
    to: '/admin/nguoi-dung',
    icon: 'users',
    upcoming: true,
  },
  {
    id: 'catalog',
    label: 'Danh mục',
    to: '/admin/danh-muc',
    icon: 'layers',
    upcoming: true,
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

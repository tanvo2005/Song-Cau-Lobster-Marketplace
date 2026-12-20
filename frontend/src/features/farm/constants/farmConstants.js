import {
  RAFT_LOCATION_CONFIG,
  parseCoordinateInput,
  roundCoordinate,
} from './raftLocationConfig'

export const FARM_LIMITS = Object.freeze({
  NAME_MIN: 2,
  NAME_MAX: 160,
  REPRESENTATIVE_MIN: 2,
  REPRESENTATIVE_MAX: 120,
  ADDRESS_MIN: 5,
  ADDRESS_MAX: 255,
  DESCRIPTION_MAX: 2000,
})

export const RAFT_LIMITS = Object.freeze({
  CODE_MIN: 1,
  CODE_MAX: 30,
  NAME_MAX: 120,
  NOTE_MAX: 500,
})

const VIETNAMESE_PHONE_REGEX = /^(?:0\d{9,10}|\+84\d{9,10})$/
const RAFT_CODE_REGEX = /^[A-Z0-9/_-]+$/

export const FARMER_SIDEBAR_ITEMS = Object.freeze([
  { id: 'overview', label: 'Tổng quan', to: '/ho-nuoi', icon: 'dashboard', upcoming: false },
  { id: 'farm', label: 'Hồ sơ hộ nuôi', to: '/ho-nuoi/ho-so-ho-nuoi', icon: 'anchor', upcoming: false },
  { id: 'rafts', label: 'Bè nuôi', to: '/ho-nuoi/be-nuoi', icon: 'waves', upcoming: false },
  { id: 'verification', label: 'Xác minh hộ nuôi', to: '/ho-nuoi/xac-minh', icon: 'shield', upcoming: false },
  { id: 'supply', label: 'Tin đăng nguồn cung', to: '/ho-nuoi/nguon-cung', icon: 'package', upcoming: false },
  { id: 'rfqs', label: 'Yêu cầu báo giá (RFQ)', to: '/ho-nuoi/rfq', icon: 'rfq', upcoming: false },
  { id: 'orders', label: 'Đơn hàng & đối soát', to: '/ho-nuoi/don-hang', icon: 'orders', upcoming: false },
  { id: 'b2c', label: 'Yêu cầu mua B2C', to: '/ho-nuoi/yeu-cau-mua', icon: 'shoppingBag', upcoming: false },
])

export const VERIFICATION_LIMITS = Object.freeze({
  MIN_FILES: 1,
  MAX_FILES: 5,
  MAX_FILE_SIZE_BYTES: 5 * 1024 * 1024,
  ALLOWED_MIMES: Object.freeze(['image/jpeg', 'image/png', 'application/pdf']),
  ALLOWED_EXTENSIONS: Object.freeze(['.jpg', '.jpeg', '.png', '.pdf']),
  ACCEPT_ATTR: '.jpg,.jpeg,.png,.pdf,image/jpeg,image/png,application/pdf',
})

export const DOC_TYPE_OPTIONS = Object.freeze([
  { value: 'id_card', label: 'CCCD / CMND' },
  { value: 'license', label: 'Giấy phép / Chứng nhận nuôi trồng' },
  { value: 'raft_photo', label: 'Ảnh bè nuôi thực tế' },
  { value: 'other', label: 'Tài liệu khác' },
])

export const DOC_TYPE_LABELS = Object.freeze({
  id_card: 'CCCD / CMND',
  license: 'Giấy phép / Chứng nhận nuôi trồng',
  raft_photo: 'Ảnh bè nuôi thực tế',
  other: 'Tài liệu khác',
})

export const VERIFICATION_REQUEST_STATUS_META = Object.freeze({
  pending: {
    label: 'Đang chờ duyệt',
    tone: 'warning',
    icon: 'clock',
  },
  approved: {
    label: 'Đã duyệt',
    tone: 'success',
    icon: 'shieldCheck',
  },
  rejected: {
    label: 'Bị từ chối',
    tone: 'danger',
    icon: 'alertCircle',
  },
})

export const VERIFICATION_STATUS_META = Object.freeze({
  unsubmitted: {
    label: 'Chưa gửi xác minh',
    tone: 'neutral',
    icon: 'fileQuestion',
    ctaLabel: 'Gửi hồ sơ xác minh',
    description:
      'Hộ nuôi chưa xác minh vẫn có thể tạo bè và gửi duyệt tin đăng. Xác minh giúp tăng độ tin cậy với thương lái.',
  },
  pending: {
    label: 'Đang chờ duyệt',
    tone: 'warning',
    icon: 'clock',
    ctaLabel: 'Xem trạng thái xác minh',
    description: 'Hồ sơ xác minh của bạn đang được quản trị viên xem xét.',
  },
  verified: {
    label: 'Đã xác minh',
    tone: 'success',
    icon: 'shieldCheck',
    ctaLabel: 'Xem chi tiết',
    description: 'Hộ nuôi đã được quản trị viên xác minh thông tin.',
  },
  rejected: {
    label: 'Bị từ chối',
    tone: 'danger',
    icon: 'alertCircle',
    ctaLabel: 'Gửi lại hồ sơ xác minh',
    description: 'Hồ sơ xác minh cần bổ sung. Vui lòng xem lý do từ chối và gửi lại.',
  },
})

export const RAFT_STATUS_META = Object.freeze({
  active: {
    label: 'Đang hoạt động',
    tone: 'success',
    icon: 'checkCircle',
  },
  inactive: {
    label: 'Ngừng sử dụng',
    tone: 'neutral',
    icon: 'pauseCircle',
  },
})

export const LOCATION_PRIVACY_META = Object.freeze({
  label: 'Chỉ công khai khu vực',
  tone: 'mint',
  icon: 'lock',
})

/**
 * Định dạng ISO timestamp sang dd/mm/yyyy tiếng Việt.
 * @param {string | null | undefined} isoDate
 * @returns {string}
 */
export function formatVietnameseDate(isoDate) {
  if (!isoDate) {
    return ''
  }
  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) {
    return ''
  }
  const day = String(date.getDate()).padStart(2, '0')
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const year = date.getFullYear()
  return `${day}/${month}/${year}`
}

/**
 * Định dạng ISO timestamp sang dd/mm/yyyy HH:mm tiếng Việt.
 * @param {string | null | undefined} isoDate
 * @returns {string}
 */
export function formatVietnameseDateTime(isoDate) {
  if (!isoDate) {
    return ''
  }
  const date = new Date(isoDate)
  if (Number.isNaN(date.getTime())) {
    return ''
  }
  const day = String(date.getDate()).padStart(2, '0')
  const month = String(date.getMonth() + 1).padStart(2, '0')
  const year = date.getFullYear()
  const hours = String(date.getHours()).padStart(2, '0')
  const minutes = String(date.getMinutes()).padStart(2, '0')
  return `${day}/${month}/${year} ${hours}:${minutes}`
}

/**
 * Định dạng dung lượng tệp sang chuỗi KB / MB dễ đọc.
 * @param {number | null | undefined} bytes
 * @returns {string}
 */
export function formatFileSize(bytes) {
  if (typeof bytes !== 'number' || !Number.isFinite(bytes) || bytes < 0) {
    return '0\u00A0KB'
  }
  if (bytes < 1024) {
    return `${bytes}\u00A0B`
  }
  if (bytes < 1024 * 1024) {
    const kb = Math.max(1, Math.round(bytes / 1024))
    return `${kb}\u00A0KB`
  }
  const mb = (bytes / (1024 * 1024)).toFixed(2).replace(/\.00$/, '')
  return `${mb}\u00A0MB`
}

/**
 * Kiểm tra một tệp xác minh theo định dạng (JPG/PNG/PDF, cấm SVG) và dung lượng tối đa 5 MB.
 * @param {File} file
 * @returns {string | null}
 */
export function validateSingleVerificationFile(file) {
  const fileName = typeof file?.name === 'string' ? file.name : 'tệp'
  const lowerName = fileName.toLowerCase()
  const mime = typeof file?.type === 'string' ? file.type.toLowerCase() : ''

  const hasValidExt = VERIFICATION_LIMITS.ALLOWED_EXTENSIONS.some((ext) => lowerName.endsWith(ext))
  const hasValidMime = mime !== '' && VERIFICATION_LIMITS.ALLOWED_MIMES.includes(mime)

  if (!hasValidExt || (mime !== '' && !hasValidMime)) {
    return `Tệp "${fileName}" không đúng định dạng. Chỉ chấp nhận JPG, PNG hoặc PDF.`
  }

  if (typeof file?.size !== 'number' || file.size <= 0) {
    return `Tệp "${fileName}" rỗng hoặc không đọc được.`
  }

  if (file.size > VERIFICATION_LIMITS.MAX_FILE_SIZE_BYTES) {
    return `Tệp "${fileName}" vượt quá dung lượng tối đa 5 MB.`
  }

  return null
}

/**
 * Kiểm tra toàn bộ danh sách tệp + doc_type trước khi gửi hồ sơ xác minh.
 * @param {Array<{ id: string, file: File, docType: string }>} items
 * @returns {{ isValid: boolean, formError: string, itemErrors: Record<string, string> }}
 */
export function validateVerificationSubmission(items) {
  /** @type {Record<string, string>} */
  const itemErrors = {}

  if (!Array.isArray(items) || items.length < VERIFICATION_LIMITS.MIN_FILES) {
    return {
      isValid: false,
      formError: 'Vui lòng chọn ít nhất 1 tài liệu để gửi xác minh.',
      itemErrors,
    }
  }

  if (items.length > VERIFICATION_LIMITS.MAX_FILES) {
    return {
      isValid: false,
      formError: 'Mỗi lần chỉ được gửi tối đa 5 tài liệu.',
      itemErrors,
    }
  }

  const validDocTypes = new Set(DOC_TYPE_OPTIONS.map((opt) => opt.value))

  for (const item of items) {
    const fileErr = validateSingleVerificationFile(item.file)
    if (fileErr) {
      itemErrors[item.id] = fileErr
      continue
    }

    if (!item.docType || !validDocTypes.has(item.docType)) {
      itemErrors[item.id] = `Vui lòng chọn loại tài liệu cho "${item.file.name}".`
    }
  }

  return {
    isValid: Object.keys(itemErrors).length === 0,
    formError: '',
    itemErrors,
  }
}

/**
 * Tạo giá trị mặc định cho biểu mẫu hồ sơ hộ nuôi.
 * @param {Record<string, unknown> | null | undefined} farm
 */
export function buildFarmFormValues(farm) {
  return {
    name: typeof farm?.name === 'string' ? farm.name : '',
    representative_name:
      typeof farm?.representative_name === 'string' ? farm.representative_name : '',
    phone: typeof farm?.phone === 'string' ? farm.phone : '',
    area_id: farm?.area_id ? String(farm.area_id) : '',
    address: typeof farm?.address === 'string' ? farm.address : '',
    description: typeof farm?.description === 'string' ? farm.description : '',
  }
}

/**
 * Kiểm tra form hồ sơ hộ nuôi đã thay đổi so với dữ liệu gốc hay chưa.
 * @param {Record<string, string>} values
 * @param {Record<string, string>} initialValues
 * @returns {boolean}
 */
export function hasFarmChanges(values, initialValues) {
  return (
    values.name.trim() !== initialValues.name.trim() ||
    values.representative_name.trim() !== initialValues.representative_name.trim() ||
    values.phone.trim() !== initialValues.phone.trim() ||
    values.area_id !== initialValues.area_id ||
    values.address.trim() !== initialValues.address.trim() ||
    values.description.trim() !== initialValues.description.trim()
  )
}

/**
 * Validate biểu mẫu hồ sơ hộ nuôi ở phía client (khớp quy tắc server).
 * @param {Record<string, string>} values
 * @param {Array<{ id: number }>} areas
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: Record<string, unknown> }}
 */
export function validateFarmForm(values, areas) {
  /** @type {Record<string, string>} */
  const errors = {}

  const trimmedName = values.name.trim()
  const trimmedRep = values.representative_name.trim()
  const trimmedPhone = values.phone.trim()
  const compactPhone = trimmedPhone.replace(/[\s.-]+/g, '')
  const trimmedAddress = values.address.trim()
  const trimmedDescription = values.description.trim()
  const areaIdNumber = Number(values.area_id)
  const validAreaIds = new Set(areas.map((item) => Number(item.id)))

  if (trimmedName.length < FARM_LIMITS.NAME_MIN || trimmedName.length > FARM_LIMITS.NAME_MAX) {
    errors.name = 'Tên hộ nuôi phải từ 2 đến 160 ký tự.'
  }

  if (
    trimmedRep.length < FARM_LIMITS.REPRESENTATIVE_MIN ||
    trimmedRep.length > FARM_LIMITS.REPRESENTATIVE_MAX
  ) {
    errors.representative_name = 'Tên người đại diện phải từ 2 đến 120 ký tự.'
  }

  if (!trimmedPhone || !VIETNAMESE_PHONE_REGEX.test(compactPhone)) {
    errors.phone = 'Số điện thoại Việt Nam không hợp lệ (bắt đầu bằng 0 hoặc +84).'
  }

  if (!values.area_id || !validAreaIds.has(areaIdNumber)) {
    errors.area_id = 'Vui lòng chọn khu vực nuôi.'
  }

  if (
    trimmedAddress.length < FARM_LIMITS.ADDRESS_MIN ||
    trimmedAddress.length > FARM_LIMITS.ADDRESS_MAX
  ) {
    errors.address = 'Địa chỉ phải từ 5 đến 255 ký tự.'
  }

  if (trimmedDescription.length > FARM_LIMITS.DESCRIPTION_MAX) {
    errors.description = 'Giới thiệu không được vượt quá 2.000 ký tự.'
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload: {
      name: trimmedName,
      representative_name: trimmedRep,
      phone: trimmedPhone,
      area_id: areaIdNumber,
      address: trimmedAddress,
      description: trimmedDescription === '' ? null : trimmedDescription,
    },
  }
}

/**
 * Tạo payload PATCH chỉ chứa các trường đã thay đổi cho hồ sơ hộ nuôi.
 * @param {Record<string, unknown>} fullPayload
 * @param {Record<string, string>} initialValues
 * @returns {Record<string, unknown>}
 */
export function buildFarmPatchPayload(fullPayload, initialValues) {
  /** @type {Record<string, unknown>} */
  const diff = {}

  if (fullPayload.name !== initialValues.name.trim()) {
    diff.name = fullPayload.name
  }
  if (fullPayload.representative_name !== initialValues.representative_name.trim()) {
    diff.representative_name = fullPayload.representative_name
  }
  if (fullPayload.phone !== initialValues.phone.trim()) {
    diff.phone = fullPayload.phone
  }
  if (String(fullPayload.area_id) !== initialValues.area_id) {
    diff.area_id = fullPayload.area_id
  }
  if (fullPayload.address !== initialValues.address.trim()) {
    diff.address = fullPayload.address
  }

  const initialDescription = initialValues.description.trim() === '' ? null : initialValues.description.trim()
  if (fullPayload.description !== initialDescription) {
    diff.description = fullPayload.description
  }

  return diff
}

/**
 * Tạo giá trị mặc định cho biểu mẫu Thêm/Sửa bè nuôi.
 * @param {Record<string, unknown> | null | undefined} raft
 */
export function buildRaftFormValues(raft) {
  return {
    code: typeof raft?.code === 'string' ? raft.code : '',
    name: typeof raft?.name === 'string' ? raft.name : '',
    area_id: raft?.area_id ? String(raft.area_id) : '',
    latitude:
      raft?.latitude !== null && raft?.latitude !== undefined ? String(raft.latitude) : '',
    longitude:
      raft?.longitude !== null && raft?.longitude !== undefined ? String(raft.longitude) : '',
    note: typeof raft?.note === 'string' ? raft.note : '',
  }
}

/**
 * Validate biểu mẫu bè nuôi phía client (khớp quy tắc server & cặp tọa độ).
 * @param {Record<string, string>} values
 * @param {Array<{ id: number }>} areas
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: Record<string, unknown> }}
 */
export function validateRaftForm(values, areas) {
  /** @type {Record<string, string>} */
  const errors = {}

  const normalizedCode = values.code.trim().toUpperCase()
  const trimmedName = values.name.trim()
  const trimmedNote = values.note.trim()
  const areaIdNumber = Number(values.area_id)
  const validAreaIds = new Set(areas.map((item) => Number(item.id)))

  const latText = values.latitude.trim()
  const lngText = values.longitude.trim()
  const hasLat = latText !== ''
  const hasLng = lngText !== ''

  if (
    normalizedCode.length < RAFT_LIMITS.CODE_MIN ||
    normalizedCode.length > RAFT_LIMITS.CODE_MAX ||
    !RAFT_CODE_REGEX.test(normalizedCode)
  ) {
    errors.code = 'Mã bè gồm 1–30 ký tự chữ không dấu, số hoặc ký tự -, _, /.'
  }

  if (trimmedName.length > RAFT_LIMITS.NAME_MAX) {
    errors.name = 'Tên bè không được vượt quá 120 ký tự.'
  }

  if (!values.area_id || !validAreaIds.has(areaIdNumber)) {
    errors.area_id = 'Vui lòng chọn khu vực nuôi.'
  }

  let parsedLat = null
  let parsedLng = null

  if (hasLat && !hasLng) {
    errors.longitude = 'Vui lòng nhập đủ cả Vĩ độ và Kinh độ.'
  } else if (!hasLat && hasLng) {
    errors.latitude = 'Vui lòng nhập đủ cả Vĩ độ và Kinh độ.'
  } else if (hasLat && hasLng) {
    const latNum = parseCoordinateInput(latText)
    const lngNum = parseCoordinateInput(lngText)

    if (
      latNum === null ||
      !Number.isFinite(latNum) ||
      latNum < RAFT_LOCATION_CONFIG.LATITUDE_MIN ||
      latNum > RAFT_LOCATION_CONFIG.LATITUDE_MAX
    ) {
      errors.latitude = 'Vĩ độ phải nằm trong khoảng -90 đến 90.'
    } else {
      parsedLat = roundCoordinate(latNum)
    }

    if (
      lngNum === null ||
      !Number.isFinite(lngNum) ||
      lngNum < RAFT_LOCATION_CONFIG.LONGITUDE_MIN ||
      lngNum > RAFT_LOCATION_CONFIG.LONGITUDE_MAX
    ) {
      errors.longitude = 'Kinh độ phải nằm trong khoảng -180 đến 180.'
    } else {
      parsedLng = roundCoordinate(lngNum)
    }
  }

  if (trimmedNote.length > RAFT_LIMITS.NOTE_MAX) {
    errors.note = 'Ghi chú không được vượt quá 500 ký tự.'
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload: {
      code: normalizedCode,
      name: trimmedName === '' ? null : trimmedName,
      area_id: areaIdNumber,
      latitude: parsedLat,
      longitude: parsedLng,
      note: trimmedNote === '' ? null : trimmedNote,
    },
  }
}

/**
 * Chuyển đổi lỗi 422 từ Laravel về map { field: firstMessage }.
 * @param {Record<string, string[]> | null | undefined} serverErrors
 * @param {string[]} allowedFields
 * @returns {Record<string, string>}
 */
export function mapServerFieldErrors(serverErrors, allowedFields) {
  /** @type {Record<string, string>} */
  const mapped = {}
  if (!serverErrors || typeof serverErrors !== 'object') {
    return mapped
  }

  for (const field of allowedFields) {
    const messages = serverErrors[field]
    if (Array.isArray(messages) && messages.length > 0 && typeof messages[0] === 'string') {
      mapped[field] = messages[0]
    }
  }

  return mapped
}

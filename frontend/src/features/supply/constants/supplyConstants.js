import {
  formatQuantityForInput,
  formatQuantityKg,
  formatQuantityNumber,
  parseDecimalToMilli,
  parseQuantityInput,
} from '../../../lib/quantityFormat'

export {
  formatQuantityForInput,
  formatQuantityKg,
  formatQuantityNumber,
  parseDecimalToMilli,
  parseQuantityInput,
}

export const SUPPLY_LIMITS = Object.freeze({
  TITLE_MIN: 5,
  TITLE_MAX: 200,
  DESCRIPTION_MAX: 5000,
  MAX_REFERENCE_PRICE: 999999999999999,
  IMAGE_MAX_COUNT: 8,
  IMAGE_MAX_SIZE_BYTES: 5 * 1024 * 1024,
  IMAGE_ALLOWED_MIMES: Object.freeze(['image/jpeg', 'image/png', 'image/webp']),
  IMAGE_ALLOWED_EXTENSIONS: Object.freeze(['.jpg', '.jpeg', '.png', '.webp']),
  IMAGE_ACCEPT_ATTR: '.jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp',
})

export const DECIMAL_QUANTITY_REGEX = /^\d{1,9}(?:\.\d{1,3})?$/
export const ISO_DATE_REGEX = /^\d{4}-\d{2}-\d{2}$/

export const SUPPLY_STATUS_META = Object.freeze({
  draft: {
    label: 'Bản nháp',
    tone: 'neutral',
    icon: 'fileEdit',
  },
  pending_review: {
    label: 'Chờ duyệt',
    tone: 'warning',
    icon: 'clock',
  },
  open: {
    label: 'Đang mở',
    tone: 'success',
    icon: 'checkCircle',
  },
  sold_out: {
    label: 'Tạm hết',
    tone: 'warning',
    icon: 'pauseCircle',
  },
  rejected: {
    label: 'Bị từ chối',
    tone: 'danger',
    icon: 'alertCircle',
  },
  hidden: {
    label: 'Bị ẩn',
    tone: 'danger',
    icon: 'eyeOff',
  },
  closed: {
    label: 'Đã kết thúc',
    tone: 'neutral',
    icon: 'archive',
  },
})

export const SUPPLY_STATUS_FILTER_OPTIONS = Object.freeze([
  { value: '', label: 'Tất cả trạng thái' },
  { value: 'draft', label: 'Bản nháp' },
  { value: 'pending_review', label: 'Chờ duyệt' },
  { value: 'open', label: 'Đang mở' },
  { value: 'sold_out', label: 'Tạm hết' },
  { value: 'rejected', label: 'Bị từ chối' },
  { value: 'hidden', label: 'Bị ẩn' },
  { value: 'closed', label: 'Đã kết thúc' },
])

export const EDITABLE_SUPPLY_STATUSES = new Set(['draft', 'rejected', 'open', 'sold_out'])
export const MODERATION_SENSITIVE_STATUSES = new Set(['open', 'sold_out'])
export const QUANTITY_UPDATABLE_STATUSES = new Set(['draft', 'open', 'sold_out'])
export const CLOSABLE_SUPPLY_STATUSES = new Set(['draft', 'rejected', 'open', 'sold_out', 'hidden'])

export const REFERENCE_PRICE_DISCLAIMER =
  'Giá tham khảo — giá cuối cùng do hai bên thương lượng trực tiếp.'

/**
 * Định dạng giá tham khảo VNĐ/kg có dấu chấm phân cách hàng nghìn.
 * @param {number | null | undefined} price
 * @returns {string}
 */
export function formatReferencePriceVnd(price) {
  if (price === null || price === undefined || price === '') {
    return 'Thỏa thuận'
  }
  const num = Number(price)
  if (!Number.isFinite(num) || num < 0) {
    return 'Thỏa thuận'
  }
  return `${Math.trunc(num).toLocaleString('vi-VN')}\u00A0đ/kg`
}

/**
 * Kiểm tra ngày YYYY-MM-DD có phải ngày lịch hợp lệ không.
 * @param {string} value
 * @returns {boolean}
 */
export function isValidCalendarDate(value) {
  if (!ISO_DATE_REGEX.test(value)) {
    return false
  }
  const [year, month, day] = value.split('-').map(Number)
  const date = new Date(Date.UTC(year, month - 1, day))
  return (
    date.getUTCFullYear() === year &&
    date.getUTCMonth() === month - 1 &&
    date.getUTCDate() === day
  )
}

/**
 * Khởi tạo giá trị form tạo/sửa tin đăng.
 * @param {Record<string, unknown> | null | undefined} listing
 */
export function buildSupplyFormValues(listing) {
  return {
    title: typeof listing?.title === 'string' ? listing.title : '',
    description: typeof listing?.description === 'string' ? listing.description : '',
    species_id: listing?.species_id ? String(listing.species_id) : '',
    size_grade_id: listing?.size_grade_id ? String(listing.size_grade_id) : '',
    raft_id: listing?.raft_id ? String(listing.raft_id) : '',
    expected_quantity_kg: formatQuantityForInput(listing?.expected_quantity_kg),
    available_quantity_kg: formatQuantityForInput(listing?.available_quantity_kg),
    reference_price:
      listing?.reference_price !== null && listing?.reference_price !== undefined
        ? String(listing.reference_price)
        : '',
    expected_harvest_date:
      typeof listing?.expected_harvest_date === 'string' ? listing.expected_harvest_date : '',
  }
}

/**
 * Kiểm tra form tin đăng đã thay đổi so với giá trị gốc hay chưa.
 * @param {Record<string, string>} values
 * @param {Record<string, string>} initialValues
 * @returns {boolean}
 */
export function hasSupplyFormChanges(values, initialValues) {
  return (
    values.title.trim() !== initialValues.title.trim() ||
    values.description.trim() !== initialValues.description.trim() ||
    values.species_id !== initialValues.species_id ||
    values.size_grade_id !== initialValues.size_grade_id ||
    values.raft_id !== initialValues.raft_id ||
    values.expected_quantity_kg.trim() !== initialValues.expected_quantity_kg.trim() ||
    values.available_quantity_kg.trim() !== initialValues.available_quantity_kg.trim() ||
    values.reference_price.trim() !== initialValues.reference_price.trim() ||
    values.expected_harvest_date.trim() !== initialValues.expected_harvest_date.trim()
  )
}

/**
 * Validate biểu mẫu tạo/sửa tin đăng nguồn cung phía client (khớp Store/UpdateSupplyListingRequest).
 * @param {Record<string, string>} values
 * @param {{ species: Array<{ id: number }>, sizeGrades: Array<{ id: number }>, rafts: Array<{ id: number }> }} catalogs
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: Record<string, unknown> }}
 */
export function validateSupplyForm(values, catalogs) {
  /** @type {Record<string, string>} */
  const errors = {}

  const trimmedTitle = values.title.trim()
  const trimmedDesc = values.description.trim()
  const speciesId = Number(values.species_id)
  const sizeGradeId = Number(values.size_grade_id)
  const raftIdRaw = values.raft_id.trim()
  const raftId = raftIdRaw === '' ? null : Number(raftIdRaw)
  const expectedStr = values.expected_quantity_kg.trim()
  const availableStr = values.available_quantity_kg.trim()
  const priceStr = values.reference_price.trim()
  const harvestDateStr = values.expected_harvest_date.trim()

  const validSpecies = new Set((catalogs.species || []).map((item) => Number(item.id)))
  const validGrades = new Set((catalogs.sizeGrades || []).map((item) => Number(item.id)))
  const validRafts = new Set((catalogs.rafts || []).map((item) => Number(item.id)))

  if (trimmedTitle.length < SUPPLY_LIMITS.TITLE_MIN || trimmedTitle.length > SUPPLY_LIMITS.TITLE_MAX) {
    errors.title = 'Tiêu đề tin đăng phải từ 5 đến 200 ký tự.'
  }

  if (trimmedDesc.length > SUPPLY_LIMITS.DESCRIPTION_MAX) {
    errors.description = 'Mô tả không được vượt quá 5.000 ký tự.'
  }

  if (!values.species_id || !validSpecies.has(speciesId)) {
    errors.species_id = 'Vui lòng chọn loại tôm hùm.'
  }

  if (!values.size_grade_id || !validGrades.has(sizeGradeId)) {
    errors.size_grade_id = 'Vui lòng chọn phân hạng kích cỡ.'
  }

  if (raftId !== null && !validRafts.has(raftId)) {
    errors.raft_id = 'Vui lòng chọn bè nuôi đang hoạt động hoặc bỏ trống.'
  }

  const expectedParsed = parseQuantityInput(expectedStr)
  if (!expectedParsed.ok) {
    errors.expected_quantity_kg =
      expectedParsed.reason === 'thousands_separator' || expectedParsed.reason === 'too_many_decimals'
        ? expectedParsed.message
        : 'Số lượng dự kiến phải lớn hơn 0 (tối đa 3 chữ số thập phân).'
  }

  const availableParsed = parseQuantityInput(availableStr, { allowZero: true })
  if (!availableParsed.ok) {
    errors.available_quantity_kg =
      availableParsed.reason === 'thousands_separator' || availableParsed.reason === 'too_many_decimals'
        ? availableParsed.message
        : 'Số lượng còn lại không hợp lệ (không âm, tối đa 3 chữ số thập phân).'
  } else if (expectedParsed.ok && availableParsed.milli > expectedParsed.milli) {
    errors.available_quantity_kg = 'Số lượng còn lại không được lớn hơn số lượng dự kiến.'
  }

  let parsedPrice = null
  if (priceStr !== '') {
    if (!/^\d+$/.test(priceStr)) {
      errors.reference_price = 'Giá tham khảo phải là số nguyên không âm (VNĐ/kg).'
    } else {
      const num = Number(priceStr)
      if (!Number.isSafeInteger(num) || num < 0 || num > SUPPLY_LIMITS.MAX_REFERENCE_PRICE) {
        errors.reference_price = 'Giá tham khảo vượt giới hạn hợp lệ.'
      } else {
        parsedPrice = num
      }
    }
  }

  if (harvestDateStr !== '' && !isValidCalendarDate(harvestDateStr)) {
    errors.expected_harvest_date = 'Ngày dự kiến thu hoạch không hợp lệ (YYYY-MM-DD).'
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload: {
      title: trimmedTitle,
      description: trimmedDesc === '' ? null : trimmedDesc,
      species_id: speciesId,
      size_grade_id: sizeGradeId,
      raft_id: raftId,
      expected_quantity_kg: expectedParsed.ok ? expectedParsed.canonical : expectedStr,
      available_quantity_kg: availableParsed.ok ? availableParsed.canonical : availableStr,
      reference_price: parsedPrice,
      expected_harvest_date: harvestDateStr === '' ? null : harvestDateStr,
    },
  }
}

/**
 * Tạo payload PATCH chỉ chứa các trường thực sự thay đổi cho tin đăng.
 * @param {Record<string, unknown>} fullPayload
 * @param {Record<string, string>} initialValues
 * @returns {Record<string, unknown>}
 */
export function buildSupplyPatchPayload(fullPayload, initialValues) {
  /** @type {Record<string, unknown>} */
  const diff = {}

  if (fullPayload.title !== initialValues.title.trim()) {
    diff.title = fullPayload.title
  }
  const initialDesc = initialValues.description.trim() === '' ? null : initialValues.description.trim()
  if (fullPayload.description !== initialDesc) {
    diff.description = fullPayload.description
  }
  if (String(fullPayload.species_id) !== initialValues.species_id) {
    diff.species_id = fullPayload.species_id
  }
  if (String(fullPayload.size_grade_id) !== initialValues.size_grade_id) {
    diff.size_grade_id = fullPayload.size_grade_id
  }
  const initialRaftId = initialValues.raft_id.trim() === '' ? null : Number(initialValues.raft_id)
  if (fullPayload.raft_id !== initialRaftId) {
    diff.raft_id = fullPayload.raft_id
  }
  const initialExpectedParsed = parseQuantityInput(initialValues.expected_quantity_kg)
  const initialExpectedCanonical = initialExpectedParsed.ok
    ? initialExpectedParsed.canonical
    : initialValues.expected_quantity_kg.trim()
  if (fullPayload.expected_quantity_kg !== initialExpectedCanonical) {
    diff.expected_quantity_kg = fullPayload.expected_quantity_kg
  }
  const initialAvailableParsed = parseQuantityInput(initialValues.available_quantity_kg, { allowZero: true })
  const initialAvailableCanonical = initialAvailableParsed.ok
    ? initialAvailableParsed.canonical
    : initialValues.available_quantity_kg.trim()
  if (fullPayload.available_quantity_kg !== initialAvailableCanonical) {
    diff.available_quantity_kg = fullPayload.available_quantity_kg
  }
  const initialPrice = initialValues.reference_price.trim() === '' ? null : Number(initialValues.reference_price)
  if (fullPayload.reference_price !== initialPrice) {
    diff.reference_price = fullPayload.reference_price
  }
  const initialDate =
    initialValues.expected_harvest_date.trim() === '' ? null : initialValues.expected_harvest_date.trim()
  if (fullPayload.expected_harvest_date !== initialDate) {
    diff.expected_harvest_date = fullPayload.expected_harvest_date
  }

  return diff
}

/**
 * Kiểm tra một tệp ảnh tin đăng (JPG/PNG/WEBP, cấm SVG/PDF, <= 5 MB).
 * @param {File} file
 * @returns {string | null}
 */
export function validateSingleSupplyImage(file) {
  const fileName = typeof file?.name === 'string' ? file.name : 'ảnh'
  const lowerName = fileName.toLowerCase()
  const mime = typeof file?.type === 'string' ? file.type.toLowerCase() : ''

  const hasValidExt = SUPPLY_LIMITS.IMAGE_ALLOWED_EXTENSIONS.some((ext) => lowerName.endsWith(ext))
  const hasValidMime = mime !== '' && SUPPLY_LIMITS.IMAGE_ALLOWED_MIMES.includes(mime)

  if (!hasValidExt || (mime !== '' && !hasValidMime)) {
    return `Ảnh "${fileName}" không đúng định dạng. Chỉ chấp nhận JPG, PNG hoặc WEBP.`
  }

  if (typeof file?.size !== 'number' || file.size <= 0) {
    return `Ảnh "${fileName}" rỗng hoặc không đọc được.`
  }

  if (file.size > SUPPLY_LIMITS.IMAGE_MAX_SIZE_BYTES) {
    return `Ảnh "${fileName}" vượt quá dung lượng tối đa 5 MB.`
  }

  return null
}

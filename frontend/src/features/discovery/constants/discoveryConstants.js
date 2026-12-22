import { parseQuantityInput } from '../../../lib/quantityFormat'

export const DISCOVERY_DEFAULTS = Object.freeze({
  PER_PAGE: 12,
  HOME_PREVIEW_PER_PAGE: 3,
  SORT: 'newest',
  PAGE: 1,
})

export const PUBLIC_SUPPLY_SORT_OPTIONS = Object.freeze([
  { value: 'newest', label: 'Mới nhất' },
  { value: 'qty_desc', label: 'Số lượng nhiều nhất' },
  { value: 'price_asc', label: 'Giá tham khảo tăng dần' },
  { value: 'price_desc', label: 'Giá tham khảo giảm dần' },
])

const ALLOWED_SORT_VALUES = new Set(PUBLIC_SUPPLY_SORT_OPTIONS.map((option) => option.value))

export const PUBLIC_PRICE_DISCLAIMER = 'Giá tham khảo · Thương lượng trực tiếp'

/**
 * Đường dẫn chuẩn cho trang chi tiết nguồn cung (kích hoạt ở lát S3-05).
 * @param {number | string} listingId
 * @returns {string}
 */
export function getSupplyDetailPath(listingId) {
  return `/nguon-cung/${encodeURIComponent(String(listingId))}`
}

/**
 * Đọc tham số lọc từ URLSearchParams thành trạng thái chuẩn hóa.
 * @param {URLSearchParams} searchParams
 */
export function parseFiltersFromSearchParams(searchParams) {
  const rawSort = (searchParams.get('sort') || '').trim()
  const sort = ALLOWED_SORT_VALUES.has(rawSort) ? rawSort : DISCOVERY_DEFAULTS.SORT

  const rawPage = Number.parseInt(searchParams.get('page') || '', 10)
  const page = Number.isInteger(rawPage) && rawPage >= 1 ? rawPage : DISCOVERY_DEFAULTS.PAGE

  return {
    q: (searchParams.get('q') || '').trim(),
    species_id: normalizePositiveIdParam(searchParams.get('species_id')),
    size_grade_id: normalizePositiveIdParam(searchParams.get('size_grade_id')),
    area_id: normalizePositiveIdParam(searchParams.get('area_id')),
    min_qty: (searchParams.get('min_qty') || '').trim(),
    max_qty: (searchParams.get('max_qty') || '').trim(),
    sort,
    page,
  }
}

/**
 * Chuyển trạng thái bộ lọc thành URLSearchParams gọn sạch cho đồng bộ 2 chiều với URL.
 * @param {{ q?: string, species_id?: string, size_grade_id?: string, area_id?: string, min_qty?: string, max_qty?: string, sort?: string, page?: number }} filters
 * @returns {URLSearchParams}
 */
export function buildSearchParamsFromFilters(filters) {
  const params = new URLSearchParams()

  const q = typeof filters.q === 'string' ? filters.q.trim() : ''
  if (q !== '') {
    params.set('q', q)
  }

  if (filters.species_id) {
    params.set('species_id', String(filters.species_id))
  }

  if (filters.size_grade_id) {
    params.set('size_grade_id', String(filters.size_grade_id))
  }

  if (filters.area_id) {
    params.set('area_id', String(filters.area_id))
  }

  const minQty = typeof filters.min_qty === 'string' ? filters.min_qty.trim() : ''
  if (minQty !== '') {
    params.set('min_qty', minQty)
  }

  const maxQty = typeof filters.max_qty === 'string' ? filters.max_qty.trim() : ''
  if (maxQty !== '') {
    params.set('max_qty', maxQty)
  }

  const sort = typeof filters.sort === 'string' && ALLOWED_SORT_VALUES.has(filters.sort)
    ? filters.sort
    : DISCOVERY_DEFAULTS.SORT
  if (sort !== DISCOVERY_DEFAULTS.SORT) {
    params.set('sort', sort)
  }

  const page = Number(filters.page)
  if (Number.isInteger(page) && page > 1) {
    params.set('page', String(page))
  }

  return params
}

/**
 * Kiểm tra khoảng số lượng tối thiểu / tối đa (kg) dùng BigInt phần nghìn, không qua float.
 * @param {string} minQtyRaw
 * @param {string} maxQtyRaw
 * @returns {string | null}
 */
export function validateQuantityRange(minQtyRaw, maxQtyRaw) {
  const minTrimmed = typeof minQtyRaw === 'string' ? minQtyRaw.trim() : ''
  const maxTrimmed = typeof maxQtyRaw === 'string' ? maxQtyRaw.trim() : ''

  let minMilli = null
  if (minTrimmed !== '') {
    const parsedMin = parseQuantityInput(minTrimmed, { allowZero: true })
    if (!parsedMin.ok) {
      return parsedMin.reason === 'thousands_separator' || parsedMin.reason === 'too_many_decimals'
        ? parsedMin.message
        : 'Số lượng tối thiểu phải là số không âm (tối đa 3 chữ số thập phân).'
    }
    minMilli = parsedMin.milli
  }

  let maxMilli = null
  if (maxTrimmed !== '') {
    const parsedMax = parseQuantityInput(maxTrimmed, { allowZero: true })
    if (!parsedMax.ok) {
      return parsedMax.reason === 'thousands_separator' || parsedMax.reason === 'too_many_decimals'
        ? parsedMax.message
        : 'Số lượng tối đa phải là số không âm (tối đa 3 chữ số thập phân).'
    }
    maxMilli = parsedMax.milli
  }

  if (minMilli !== null && maxMilli !== null && maxMilli < minMilli) {
    return 'Số lượng tối đa phải lớn hơn hoặc bằng số lượng tối thiểu.'
  }

  return null
}

/**
 * Đếm số tiêu chí lọc đang kích hoạt (không tính sắp xếp hay phân trang).
 * @param {{ q: string, species_id: string, size_grade_id: string, area_id: string, min_qty: string, max_qty: string }} filters
 * @returns {number}
 */
export function countActiveFilters(filters) {
  let count = 0
  if (filters.q) count += 1
  if (filters.species_id) count += 1
  if (filters.size_grade_id) count += 1
  if (filters.area_id) count += 1
  if (filters.min_qty) count += 1
  if (filters.max_qty) count += 1
  return count
}

/**
 * Định dạng giá tham khảo VNĐ/kg trên giao diện công khai.
 * @param {number | null | undefined} price
 * @returns {string}
 */
export function formatPublicReferencePrice(price) {
  if (price === null || price === undefined || price === '') {
    return 'Liên hệ báo giá'
  }
  const num = Number(price)
  if (!Number.isFinite(num) || num < 0) {
    return 'Liên hệ báo giá'
  }
  return `${Math.trunc(num).toLocaleString('vi-VN')}\u00A0đ/kg`
}

/**
 * Định dạng ngày dự kiến thu hoạch YYYY-MM-DD sang DD/MM/YYYY.
 * @param {string | null | undefined} isoDate
 * @returns {string}
 */
export function formatHarvestDate(isoDate) {
  if (typeof isoDate !== 'string' || !/^\d{4}-\d{2}-\d{2}$/.test(isoDate)) {
    return 'Linh hoạt'
  }
  const [year, month, day] = isoDate.split('-')
  return `${day}/${month}/${year}`
}

/**
 * @param {string | null} raw
 * @returns {string}
 */
function normalizePositiveIdParam(raw) {
  if (typeof raw !== 'string') {
    return ''
  }
  const trimmed = raw.trim()
  return /^[1-9]\d*$/.test(trimmed) ? trimmed : ''
}

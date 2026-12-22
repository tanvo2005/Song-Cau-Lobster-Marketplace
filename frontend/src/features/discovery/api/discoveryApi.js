import { httpClient } from '../../../lib/httpClient'
import { DISCOVERY_DEFAULTS } from '../constants/discoveryConstants'

/**
 * Tìm kiếm và lọc nguồn cung đang mở bán công khai (GET /api/v1/supply-listings, S3-01).
 * @param {{ q?: string, species_id?: string, size_grade_id?: string, area_id?: string, min_qty?: string, max_qty?: string, sort?: string, page?: number, per_page?: number }} [filters]
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchPublicSupplyListings(filters = {}, options = {}) {
  const params = new URLSearchParams()

  if (filters.q && filters.q.trim() !== '') {
    params.set('q', filters.q.trim())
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
  if (filters.min_qty && filters.min_qty.trim() !== '') {
    params.set('min_qty', filters.min_qty.trim())
  }
  if (filters.max_qty && filters.max_qty.trim() !== '') {
    params.set('max_qty', filters.max_qty.trim())
  }
  if (filters.sort) {
    params.set('sort', filters.sort)
  }

  params.set('per_page', String(filters.per_page ?? DISCOVERY_DEFAULTS.PER_PAGE))
  params.set('page', String(filters.page ?? DISCOVERY_DEFAULTS.PAGE))

  const response = await httpClient.get(`/supply-listings?${params.toString()}`, {
    signal: options.signal,
    skipAuth: true,
  })

  return {
    items: Array.isArray(response?.data) ? response.data : [],
    meta: response?.meta ?? {
      current_page: filters.page ?? DISCOVERY_DEFAULTS.PAGE,
      last_page: 1,
      per_page: filters.per_page ?? DISCOVERY_DEFAULTS.PER_PAGE,
      total: 0,
    },
  }
}

/**
 * Lấy chi tiết một tin đăng nguồn cung công khai (GET /api/v1/supply-listings/{id}, S3-02).
 * @param {number | string} listingId
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchPublicSupplyDetail(listingId, options = {}) {
  const response = await httpClient.get(
    `/supply-listings/${encodeURIComponent(String(listingId))}`,
    {
      signal: options.signal,
      skipAuth: true,
    },
  )

  return response?.data ?? null
}

/**
 * Lấy dữ liệu tổng hợp công khai theo từng khu vực cho bản đồ vùng nuôi (GET /api/v1/map/areas, S3-03).
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchPublicMapAreas(options = {}) {
  const response = await httpClient.get('/map/areas', {
    signal: options.signal,
    skipAuth: true,
  })

  const items = Array.isArray(response?.data) ? response.data : []

  return {
    items,
    meta: response?.meta ?? {
      location_precision: 'area_only',
      total_areas: items.length,
      total_open_listings: 0,
    },
  }
}

/**
 * Tải đồng thời 3 danh mục công khai phục vụ bộ lọc (areas, lobster-species, size-grades).
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchDiscoveryCatalogs(options = {}) {
  const requestOptions = {
    signal: options.signal,
    skipAuth: true,
  }

  const [areasResponse, speciesResponse, sizeGradesResponse] = await Promise.all([
    httpClient.get('/areas?per_page=100', requestOptions),
    httpClient.get('/lobster-species?per_page=100', requestOptions),
    httpClient.get('/size-grades?per_page=100', requestOptions),
  ])

  return {
    areas: Array.isArray(areasResponse?.data) ? areasResponse.data : [],
    species: Array.isArray(speciesResponse?.data) ? speciesResponse.data : [],
    sizeGrades: Array.isArray(sizeGradesResponse?.data) ? sizeGradesResponse.data : [],
  }
}

/**
 * Tải danh sách loài tôm hùm công khai cho bộ lọc nhanh trên trang chủ.
 * @param {{ signal?: AbortSignal }} [options]
 */
export async function fetchPublicSpeciesOptions(options = {}) {
  const response = await httpClient.get('/lobster-species?per_page=100', {
    signal: options.signal,
    skipAuth: true,
  })

  return Array.isArray(response?.data) ? response.data : []
}

/**
 * Lấy số liệu tổng hợp công khai cho trang chủ (GET /api/v1/public/stats).
 * @param {{ signal?: AbortSignal }} [options]
 * @returns {Promise<{ farms_count: number, rafts_count: number, open_supply_quantity_kg: string } | null>}
 */
export async function fetchPublicStats(options = {}) {
  const response = await httpClient.get('/public/stats', {
    signal: options.signal,
    skipAuth: true,
  })

  const payload = response?.data
  if (!payload || typeof payload !== 'object' || Array.isArray(payload)) {
    return null
  }

  const farmsCount = Number(payload.farms_count)
  const raftsCount = Number(payload.rafts_count)
  const openSupplyQty =
    typeof payload.open_supply_quantity_kg === 'string'
      ? payload.open_supply_quantity_kg.trim()
      : null

  if (
    !Number.isInteger(farmsCount) ||
    farmsCount < 0 ||
    !Number.isInteger(raftsCount) ||
    raftsCount < 0 ||
    !openSupplyQty
  ) {
    return null
  }

  return {
    farms_count: farmsCount,
    rafts_count: raftsCount,
    open_supply_quantity_kg: openSupplyQty,
  }
}

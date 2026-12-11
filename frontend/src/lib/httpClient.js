import { AUTH_MESSAGES } from '../constants/auth'
import { getToken as readStoredToken } from './tokenStorage'

export const DEFAULT_API_BASE_URL = 'http://localhost:8000/api/v1'

/**
 * @typedef {Record<string, string[]>} ValidationErrors
 */

/**
 * @typedef {Object} RequestOptions
 * @property {string} [method]
 * @property {Record<string, string>} [headers]
 * @property {unknown} [body]
 * @property {AbortSignal} [signal]
 * @property {'json' | 'blob'} [responseType]
 * @property {boolean} [skipAuth]
 * @property {boolean} [skipUnauthorizedHandler]
 * @property {boolean} [skipForbiddenHandler]
 */

/**
 * @typedef {Object} HttpHandlers
 * @property {(error: ApiError, context: { path: string, method: string }) => void} [onUnauthorized]
 * @property {(error: ApiError, context: { path: string, method: string }) => void} [onForbidden]
 */

/**
 * @typedef {Object} HttpClientConfig
 * @property {string} [baseUrl]
 * @property {() => string | null} [getToken]
 * @property {typeof fetch} [fetchImpl]
 * @property {(error: ApiError, context: { path: string, method: string }) => void} [onUnauthorized]
 * @property {(error: ApiError, context: { path: string, method: string }) => void} [onForbidden]
 */

/**
 * Lỗi chuẩn hóa từ tầng HTTP client, che giấu chi tiết kỹ thuật và token.
 */
export class ApiError extends Error {
  /**
   * @param {Object} params
   * @param {number} params.status
   * @param {string} params.message
   * @param {ValidationErrors | null} [params.errors]
   */
  constructor({ status, message, errors = null }) {
    super(message)
    this.name = 'ApiError'
    this.status = status
    this.errors = errors
    this.isUnauthorized = status === 401
    this.isForbidden = status === 403
  }
}

/**
 * Chuẩn hóa base URL API từ biến môi trường.
 * @param {string | undefined | null} rawBaseUrl
 * @returns {string}
 */
export function resolveApiBaseUrl(rawBaseUrl) {
  if (typeof rawBaseUrl !== 'string' || rawBaseUrl.trim() === '') {
    return DEFAULT_API_BASE_URL
  }

  return rawBaseUrl.trim().replace(/\/+$/, '')
}

/**
 * Ghép base URL và đường dẫn endpoint an toàn.
 * @param {string} baseUrl
 * @param {string} path
 * @returns {string}
 */
function buildRequestUrl(baseUrl, path) {
  const normalizedPath = path.startsWith('/') ? path : `/${path}`
  return `${baseUrl}${normalizedPath}`
}

/**
 * Đọc JSON an toàn từ Response; trả null nếu rỗng hoặc không phải JSON.
 * @param {Response} response
 * @returns {Promise<Record<string, unknown> | null>}
 */
async function readJsonSafely(response) {
  if (response.status === 204) {
    return null
  }

  const rawText = await response.text()
  if (!rawText || rawText.trim() === '') {
    return null
  }

  try {
    const parsed = JSON.parse(rawText)
    return parsed && typeof parsed === 'object' ? parsed : null
  } catch {
    return null
  }
}

/**
 * Chọn thông báo tiếng Việt thân thiện khi phản hồi lỗi từ server.
 * @param {number} status
 * @param {Record<string, unknown> | null} payload
 * @returns {string}
 */
function resolveErrorMessage(status, payload) {
  if (payload && typeof payload.message === 'string' && payload.message.trim() !== '') {
    return payload.message
  }

  if (status === 401) {
    return AUTH_MESSAGES.unauthenticated
  }

  if (status === 403) {
    return AUTH_MESSAGES.forbidden
  }

  return AUTH_MESSAGES.unknownError
}

/**
 * Tạo HTTP client dùng chung cho frontend.
 * @param {HttpClientConfig} [config]
 */
export function createHttpClient(config = {}) {
  const baseUrl = resolveApiBaseUrl(config.baseUrl)
  const getToken = config.getToken ?? readStoredToken
  const fetchImpl = config.fetchImpl ?? ((...args) => globalThis.fetch(...args))

  /** @type {HttpHandlers} */
  const handlers = {
    onUnauthorized: config.onUnauthorized,
    onForbidden: config.onForbidden,
  }

  /**
   * Cập nhật callback xử lý 401/403 tập trung.
   * @param {HttpHandlers} nextHandlers
   */
  function setHandlers(nextHandlers = {}) {
    handlers.onUnauthorized = nextHandlers.onUnauthorized
    handlers.onForbidden = nextHandlers.onForbidden
  }

  /**
   * Thực hiện HTTP request tới API backend.
   * @template T
   * @param {string} path
   * @param {RequestOptions} [options]
   * @returns {Promise<T>}
   */
  async function request(path, options = {}) {
    const method = (options.method ?? 'GET').toUpperCase()
    const responseType = options.responseType ?? 'json'
    const isFormData = typeof FormData !== 'undefined' && options.body instanceof FormData

    /** @type {Record<string, string>} */
    const headers = {
      Accept: responseType === 'blob' ? '*/*' : 'application/json',
      ...options.headers,
    }

    if (options.body !== undefined && !isFormData && !headers['Content-Type']) {
      headers['Content-Type'] = 'application/json'
    }

    const token = options.skipAuth ? null : getToken()
    if (token && !headers.Authorization) {
      headers.Authorization = `Bearer ${token}`
    }

    const body = options.body === undefined || isFormData || typeof options.body === 'string'
      ? options.body
      : JSON.stringify(options.body)

    let response
    try {
      response = await fetchImpl(buildRequestUrl(baseUrl, path), {
        method,
        headers,
        body,
        signal: options.signal,
      })
    } catch (error) {
      if (error && typeof error === 'object' && error.name === 'AbortError') {
        throw error
      }

      throw new ApiError({
        status: 0,
        message: AUTH_MESSAGES.networkError,
      })
    }

    if (!response.ok) {
      const payload = await readJsonSafely(response)
      const apiError = new ApiError({
        status: response.status,
        message: resolveErrorMessage(response.status, payload),
        errors: payload && payload.errors && typeof payload.errors === 'object'
          ? /** @type {ValidationErrors} */ (payload.errors)
          : null,
      })

      if (apiError.isUnauthorized && !options.skipUnauthorizedHandler) {
        handlers.onUnauthorized?.(apiError, { path, method })
      }

      if (apiError.isForbidden && !options.skipForbiddenHandler) {
        handlers.onForbidden?.(apiError, { path, method })
      }

      throw apiError
    }

    if (responseType === 'blob') {
      const rawBlob = await response.blob()
      if (
        typeof Blob !== 'undefined' &&
        !(rawBlob instanceof Blob) &&
        typeof rawBlob.arrayBuffer === 'function'
      ) {
        return /** @type {T} */ (new Blob([await rawBlob.arrayBuffer()], { type: rawBlob.type }))
      }
      return /** @type {T} */ (rawBlob)
    }

    const payload = await readJsonSafely(response)
    return /** @type {T} */ (payload)
  }

  return {
    request,
    setHandlers,
    get: (path, options) => request(path, { ...options, method: 'GET' }),
    getBlob: (path, options) => request(path, { ...options, method: 'GET', responseType: 'blob' }),
    post: (path, body, options) => request(path, { ...options, method: 'POST', body }),
    put: (path, body, options) => request(path, { ...options, method: 'PUT', body }),
    patch: (path, body, options) => request(path, { ...options, method: 'PATCH', body }),
    delete: (path, options) => request(path, { ...options, method: 'DELETE' }),
  }
}

const envBaseUrl = typeof import.meta !== 'undefined' && import.meta.env
  ? import.meta.env.VITE_API_BASE_URL
  : undefined

export const httpClient = createHttpClient({
  baseUrl: envBaseUrl,
})

/**
 * Đăng ký handler tập trung cho HTTP client dùng chung.
 * @param {HttpHandlers} handlers
 */
export function setHttpHandlers(handlers) {
  httpClient.setHandlers(handlers)
}

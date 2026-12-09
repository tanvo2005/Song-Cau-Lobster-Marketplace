import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError, httpClient } from '../../../lib/httpClient'

/**
 * @typedef {Object} AuthUser
 * @property {number} id
 * @property {string} full_name
 * @property {string} email
 * @property {string} phone
 * @property {string} status
 * @property {{ code: string, name: string }} role
 * @property {string} [created_at]
 */

/**
 * @typedef {Object} TraderProfile
 * @property {number} user_id
 * @property {string | null} business_name
 * @property {string | null} address
 * @property {string | null} note
 * @property {string} [created_at]
 * @property {string} [updated_at]
 */

/**
 * @typedef {Object} CurrentProfileResult
 * @property {AuthUser} user
 * @property {TraderProfile | null} traderProfile
 */

/**
 * Lấy thông tin hồ sơ người dùng đang đăng nhập từ GET /api/v1/me.
 * @param {import('../../../lib/httpClient').RequestOptions} [options]
 * @returns {Promise<CurrentProfileResult>}
 */
export async function fetchCurrentUser(options = {}) {
  const response = await httpClient.get('/me', options)
  const payload = response && typeof response === 'object' ? response.data : null

  if (!payload || typeof payload !== 'object' || !payload.user || typeof payload.user !== 'object') {
    throw new ApiError({
      status: 500,
      message: AUTH_MESSAGES.unknownError,
    })
  }

  return {
    user: /** @type {AuthUser} */ (payload.user),
    traderProfile: payload.trader_profile && typeof payload.trader_profile === 'object'
      ? /** @type {TraderProfile} */ (payload.trader_profile)
      : null,
  }
}

/**
 * Thu hồi Bearer token hiện tại qua POST /api/v1/auth/logout.
 * @returns {Promise<{ message?: string } | null>}
 */
export function logoutSession() {
  return httpClient.post('/auth/logout', undefined, {
    skipUnauthorizedHandler: true,
  })
}

/**
 * Đăng ký tài khoản mới qua POST /api/v1/auth/register.
 * @param {import('../utils/registerValidation').RegisterFormValues} payload
 * @returns {Promise<{ user: AuthUser, token: string, message: string }>}
 */
export async function registerAccount(payload) {
  const response = await httpClient.post('/auth/register', payload, {
    skipAuth: true,
    skipUnauthorizedHandler: true,
  })
  const data = response && typeof response === 'object' ? response.data : null

  if (
    !data
    || typeof data !== 'object'
    || !data.user
    || typeof data.user !== 'object'
    || typeof data.token !== 'string'
    || data.token.trim() === ''
  ) {
    throw new ApiError({
      status: 500,
      message: AUTH_MESSAGES.unknownError,
    })
  }

  return {
    user: /** @type {AuthUser} */ (data.user),
    token: data.token,
    message: typeof response.message === 'string' ? response.message : 'Đăng ký thành công.',
  }
}

/**
 * Đăng nhập bằng email và mật khẩu qua POST /api/v1/auth/login.
 * @param {import('../utils/loginValidation').LoginFormValues} payload
 * @returns {Promise<{ user: AuthUser, token: string, message: string }>}
 */
export async function loginAccount(payload) {
  const response = await httpClient.post('/auth/login', payload, {
    skipAuth: true,
    skipUnauthorizedHandler: true,
    skipForbiddenHandler: true,
  })
  const data = response && typeof response === 'object' ? response.data : null

  if (
    !data
    || typeof data !== 'object'
    || !data.user
    || typeof data.user !== 'object'
    || typeof data.token !== 'string'
    || data.token.trim() === ''
  ) {
    throw new ApiError({
      status: 500,
      message: AUTH_MESSAGES.unknownError,
    })
  }

  return {
    user: /** @type {AuthUser} */ (data.user),
    token: data.token,
    message: typeof response.message === 'string' ? response.message : 'Đăng nhập thành công.',
  }
}

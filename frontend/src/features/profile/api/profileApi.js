import { AUTH_MESSAGES } from '../../../constants/auth'
import { ApiError, httpClient } from '../../../lib/httpClient'

/**
 * Cập nhật hồ sơ cá nhân của tài khoản đang đăng nhập qua PATCH /api/v1/me.
 * @param {Record<string, string>} payload
 * @returns {Promise<{ user: import('../../auth/api/authApi').AuthUser, traderProfile: import('../../auth/api/authApi').TraderProfile | null, message: string }>}
 */
export async function updateCurrentProfile(payload) {
  const response = await httpClient.patch('/me', payload)
  const data = response && typeof response === 'object' ? response.data : null

  if (!data || typeof data !== 'object' || !data.user || typeof data.user !== 'object') {
    throw new ApiError({
      status: 500,
      message: AUTH_MESSAGES.unknownError,
    })
  }

  return {
    user: data.user,
    traderProfile: data.trader_profile && typeof data.trader_profile === 'object'
      ? data.trader_profile
      : null,
    message: typeof response.message === 'string'
      ? response.message
      : 'Cập nhật hồ sơ thành công.',
  }
}

import { USER_STATUS } from '../../../constants/auth'

const VN_PHONE_PATTERN = /^(?:0\d{9,10}|\+84\d{9,10})$/

export const PROFILE_LIMITS = Object.freeze({
  FULL_NAME_MIN: 2,
  FULL_NAME_MAX: 120,
  BUSINESS_NAME_MAX: 160,
  ADDRESS_MAX: 255,
  NOTE_MAX: 500,
})

export const USER_STATUS_LABELS = Object.freeze({
  [USER_STATUS.ACTIVE]: 'Đang hoạt động',
  [USER_STATUS.PENDING]: 'Chờ kích hoạt',
  [USER_STATUS.LOCKED]: 'Đã bị khóa',
})

/**
 * @typedef {Object} ProfileFormValues
 * @property {string} full_name
 * @property {string} phone
 * @property {string} business_name
 * @property {string} address
 * @property {string} note
 */

/**
 * Khởi tạo giá trị biểu mẫu từ dữ liệu hồ sơ server trả về.
 * @param {import('../../auth/api/authApi').AuthUser | null | undefined} user
 * @param {import('../../auth/api/authApi').TraderProfile | null | undefined} traderProfile
 * @returns {ProfileFormValues}
 */
export function buildProfileFormValues(user, traderProfile) {
  return {
    full_name: typeof user?.full_name === 'string' ? user.full_name : '',
    phone: typeof user?.phone === 'string' ? user.phone : '',
    business_name: typeof traderProfile?.business_name === 'string' ? traderProfile.business_name : '',
    address: typeof traderProfile?.address === 'string' ? traderProfile.address : '',
    note: typeof traderProfile?.note === 'string' ? traderProfile.note : '',
  }
}

/**
 * Kiểm tra người dùng có thay đổi dữ liệu so với bản đã tải hay không.
 * @param {ProfileFormValues} values
 * @param {ProfileFormValues} initialValues
 * @param {boolean} isTrader
 * @returns {boolean}
 */
export function hasProfileChanges(values, initialValues, isTrader) {
  if (
    values.full_name !== initialValues.full_name
    || values.phone !== initialValues.phone
  ) {
    return true
  }

  if (!isTrader) {
    return false
  }

  return (
    values.business_name !== initialValues.business_name
    || values.address !== initialValues.address
    || values.note !== initialValues.note
  )
}

/**
 * Kiểm tra và chuẩn hóa dữ liệu cập nhật hồ sơ cá nhân theo UpdateProfileRequest.
 * @param {ProfileFormValues} values
 * @param {boolean} isTrader
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: Record<string, string> }}
 */
export function validateProfileForm(values, isTrader) {
  const fullName = typeof values.full_name === 'string' ? values.full_name.trim() : ''
  const phone = typeof values.phone === 'string' ? values.phone.trim().replace(/[\s.-]+/g, '') : ''

  /** @type {Record<string, string>} */
  const errors = {}

  if (!fullName) {
    errors.full_name = 'Vui lòng nhập họ và tên.'
  } else if (fullName.length < PROFILE_LIMITS.FULL_NAME_MIN) {
    errors.full_name = `Họ và tên phải có ít nhất ${PROFILE_LIMITS.FULL_NAME_MIN} ký tự.`
  } else if (fullName.length > PROFILE_LIMITS.FULL_NAME_MAX) {
    errors.full_name = `Họ và tên không được dài hơn ${PROFILE_LIMITS.FULL_NAME_MAX} ký tự.`
  }

  if (!phone) {
    errors.phone = 'Vui lòng nhập số điện thoại.'
  } else if (!VN_PHONE_PATTERN.test(phone)) {
    errors.phone = 'Số điện thoại không đúng định dạng Việt Nam (ví dụ: 0901234567 hoặc +84901234567).'
  }

  /** @type {Record<string, string>} */
  const payload = {
    full_name: fullName,
    phone,
  }

  if (isTrader) {
    const businessName = typeof values.business_name === 'string' ? values.business_name.trim() : ''
    const address = typeof values.address === 'string' ? values.address.trim() : ''
    const note = typeof values.note === 'string' ? values.note.trim() : ''

    if (businessName.length > PROFILE_LIMITS.BUSINESS_NAME_MAX) {
      errors.business_name = `Tên cơ sở không được dài hơn ${PROFILE_LIMITS.BUSINESS_NAME_MAX} ký tự.`
    }
    if (address.length > PROFILE_LIMITS.ADDRESS_MAX) {
      errors.address = `Địa chỉ không được dài hơn ${PROFILE_LIMITS.ADDRESS_MAX} ký tự.`
    }
    if (note.length > PROFILE_LIMITS.NOTE_MAX) {
      errors.note = `Ghi chú không được dài hơn ${PROFILE_LIMITS.NOTE_MAX} ký tự.`
    }

    payload.business_name = businessName
    payload.address = address
    payload.note = note
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload,
  }
}

/**
 * Chuyển lỗi 422 dạng mảng từ Laravel sang chuỗi lỗi đầu tiên theo từng trường.
 * @param {Record<string, string[]> | null | undefined} serverErrors
 * @returns {Record<string, string>}
 */
export function mapProfileServerErrors(serverErrors) {
  if (!serverErrors || typeof serverErrors !== 'object') {
    return {}
  }

  /** @type {Record<string, string>} */
  const mapped = {}

  for (const [field, messages] of Object.entries(serverErrors)) {
    if (Array.isArray(messages) && typeof messages[0] === 'string' && messages[0].trim() !== '') {
      mapped[field] = messages[0]
    }
  }

  return mapped
}

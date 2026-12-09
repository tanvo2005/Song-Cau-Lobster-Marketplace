import { ROLE_CODES } from '../../../constants/auth'

/**
 * Danh sách vai trò được phép tự đăng ký (ADMIN không bao giờ có ở đây).
 * @readonly
 */
export const SELF_REGISTRABLE_ROLES = Object.freeze([
  {
    code: ROLE_CODES.FARMER,
    label: 'Hộ nuôi',
    description: 'Đăng thông tin hộ nuôi, bè nuôi và giới thiệu nguồn cung tôm hùm.',
  },
  {
    code: ROLE_CODES.TRADER,
    label: 'Thương lái / Người mua sỉ',
    description: 'Tìm nguồn hàng theo chủng loại, gửi yêu cầu báo giá và thương lượng.',
  },
  {
    code: ROLE_CODES.CUSTOMER,
    label: 'Khách hàng cá nhân',
    description: 'Khám phá nguồn tôm hùm Sông Cầu và gửi yêu cầu mua trực tiếp.',
  },
])

const ALLOWED_ROLE_SET = new Set(SELF_REGISTRABLE_ROLES.map((item) => item.code))
const EMAIL_PATTERN = /^[^\s@]+@[^\s@]+\.[^\s@]+$/
const VN_PHONE_PATTERN = /^(?:0\d{9,10}|\+84\d{9,10})$/
const HAS_LETTER_PATTERN = /\p{L}/u
const HAS_DIGIT_PATTERN = /\d/

/**
 * @typedef {Object} RegisterFormValues
 * @property {string} role
 * @property {string} full_name
 * @property {string} email
 * @property {string} phone
 * @property {string} password
 * @property {string} password_confirmation
 */

/**
 * Chuẩn hóa dữ liệu biểu mẫu đăng ký trước khi kiểm tra và gửi API.
 * @param {RegisterFormValues} values
 * @returns {RegisterFormValues}
 */
export function normalizeRegisterInput(values) {
  return {
    role: typeof values.role === 'string' ? values.role.trim().toUpperCase() : '',
    full_name: typeof values.full_name === 'string' ? values.full_name.trim() : '',
    email: typeof values.email === 'string' ? values.email.trim().toLowerCase() : '',
    phone: typeof values.phone === 'string' ? values.phone.trim().replace(/[\s.-]+/g, '') : '',
    password: typeof values.password === 'string' ? values.password : '',
    password_confirmation:
      typeof values.password_confirmation === 'string' ? values.password_confirmation : '',
  }
}

/**
 * Kiểm tra dữ liệu đăng ký phía client theo quy tắc của RegisterRequest.
 * @param {RegisterFormValues} values
 * @returns {{ isValid: boolean, errors: Record<string, string>, payload: RegisterFormValues }}
 */
export function validateRegisterForm(values) {
  const payload = normalizeRegisterInput(values)
  /** @type {Record<string, string>} */
  const errors = {}

  if (!payload.role || !ALLOWED_ROLE_SET.has(payload.role)) {
    errors.role = 'Vui lòng chọn vai trò tham gia.'
  }

  if (!payload.full_name) {
    errors.full_name = 'Vui lòng nhập họ và tên.'
  } else if (payload.full_name.length < 2) {
    errors.full_name = 'Họ và tên phải có ít nhất 2 ký tự.'
  } else if (payload.full_name.length > 120) {
    errors.full_name = 'Họ và tên không được dài hơn 120 ký tự.'
  }

  if (!payload.email) {
    errors.email = 'Vui lòng nhập email.'
  } else if (!EMAIL_PATTERN.test(payload.email)) {
    errors.email = 'Email phải là địa chỉ email hợp lệ.'
  } else if (payload.email.length > 190) {
    errors.email = 'Email không được dài hơn 190 ký tự.'
  }

  if (!payload.phone) {
    errors.phone = 'Vui lòng nhập số điện thoại.'
  } else if (!VN_PHONE_PATTERN.test(payload.phone)) {
    errors.phone = 'Số điện thoại không đúng định dạng Việt Nam (ví dụ: 0901234567 hoặc +84901234567).'
  }

  if (!payload.password) {
    errors.password = 'Vui lòng nhập mật khẩu.'
  } else if (payload.password.length < 8) {
    errors.password = 'Mật khẩu phải có ít nhất 8 ký tự.'
  } else if (!HAS_LETTER_PATTERN.test(payload.password)) {
    errors.password = 'Mật khẩu phải có ít nhất một chữ cái.'
  } else if (!HAS_DIGIT_PATTERN.test(payload.password)) {
    errors.password = 'Mật khẩu phải có ít nhất một chữ số.'
  }

  if (!payload.password_confirmation) {
    errors.password_confirmation = 'Vui lòng nhập lại mật khẩu xác nhận.'
  } else if (payload.password && payload.password_confirmation !== payload.password) {
    errors.password_confirmation = 'Mật khẩu xác nhận không khớp.'
  }

  return {
    isValid: Object.keys(errors).length === 0,
    errors,
    payload,
  }
}

/**
 * Chuyển đối tượng errors dạng mảng của Laravel 422 thành thông báo đầu tiên theo từng trường.
 * @param {Record<string, string[]> | null | undefined} serverErrors
 * @returns {Record<string, string>}
 */
export function mapServerFieldErrors(serverErrors) {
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


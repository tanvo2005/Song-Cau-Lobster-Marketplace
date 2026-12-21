/**
 * Định dạng và phân tích khối lượng (kg) theo chuẩn Việt Nam bằng CHUỖI và BigInt.
 * Tuyệt đối không chuyển đổi qua float để tránh sai số và tránh nhầm lẫn "52.000 kg" thành 52 nghìn kg.
 *
 * Hợp đồng API giữ nguyên chuỗi DECIMAL(12,3) chuẩn dấu chấm (VD "52.000", "1250.500").
 */

export const QUANTITY_THOUSANDS_SEPARATOR_ERROR =
  'Dấu chấm dùng để ngăn cách hàng nghìn. Hãy nhập phần thập phân bằng dấu phẩy, ví dụ 1250 hoặc 52,5.'

const CANONICAL_DECIMAL_REGEX = /^\d+(?:\.\d+)?$/
const MAX_INTEGER_DIGITS = 9
const MAX_FRACTION_DIGITS = 3

/**
 * Tách và chuẩn hóa một giá trị API/chuỗi số không âm hợp lệ thành { intPart, fracPart } đã bỏ số 0 thừa.
 * @param {string | number | null | undefined} raw
 * @returns {{ intPart: string, fracPart: string } | null}
 */
function splitNonNegativeDecimal(raw) {
  if (raw === null || raw === undefined) {
    return null
  }
  if (typeof raw === 'number') {
    if (!Number.isFinite(raw) || raw < 0) {
      return null
    }
    raw = String(raw)
  }
  if (typeof raw !== 'string') {
    return null
  }

  const trimmed = raw.trim()
  if (trimmed === '' || !CANONICAL_DECIMAL_REGEX.test(trimmed)) {
    return null
  }

  const [rawInt, rawFrac = ''] = trimmed.split('.')
  const intPart = rawInt.replace(/^0+(?=\d)/, '') || '0'
  const fracPart = rawFrac.replace(/0+$/, '')

  return { intPart, fracPart }
}

/**
 * Định dạng phần số khối lượng theo chuẩn Việt Nam (không kèm đơn vị " kg").
 * - "52.000" -> "52"
 * - "52.500" -> "52,5"
 * - "0.250" -> "0,25"
 * - "1250.000" -> "1.250"
 * - "1250.5" -> "1.250,5"
 * - "12.345" -> "12,345"
 * - null / rỗng / không hợp lệ -> "—"
 *
 * @param {string | number | null | undefined} raw
 * @returns {string}
 */
export function formatQuantityNumber(raw) {
  const parts = splitNonNegativeDecimal(raw)
  if (!parts) {
    return '—'
  }

  const groupedInt =
    parts.intPart.length >= 4
      ? parts.intPart.replace(/\B(?=(\d{3})+(?!\d))/g, '.')
      : parts.intPart

  return parts.fracPart ? `${groupedInt},${parts.fracPart}` : groupedInt
}

/**
 * Định dạng khối lượng hiển thị kèm đơn vị " kg" (VD "52 kg", "1.250,5 kg", "—").
 * @param {string | number | null | undefined} raw
 * @returns {string}
 */
export function formatQuantityKg(raw) {
  const formatted = formatQuantityNumber(raw)
  if (formatted === '—') {
    return '—'
  }
  return `${formatted} kg`
}

/**
 * Định dạng giá trị điền sẵn trong ô nhập khi sửa: rút gọn, dấu phẩy thập phân, KHÔNG có dấu chấm hàng nghìn
 * (VD "52.000" -> "52", "52.500" -> "52,5", "1250.000" -> "1250", "1250.500" -> "1250,5").
 * @param {string | number | null | undefined} raw
 * @returns {string}
 */
export function formatQuantityForInput(raw) {
  const parts = splitNonNegativeDecimal(raw)
  if (!parts) {
    return ''
  }
  return parts.fracPart ? `${parts.intPart},${parts.fracPart}` : parts.intPart
}

/**
 * Phân tích đầu vào từ ô nhập khối lượng người dùng (chấp nhận "," hoặc "." làm dấu thập phân, tối đa 3 số lẻ).
 * - Từ chối mẫu giống ngăn cách hàng nghìn ("1.250", "12.500", "1.250.000", "52.000") mà không tự đoán.
 * - Trả chuỗi canonical chuẩn dấu chấm đã bỏ số 0 thừa để gửi API (VD "52.5", "1250") và BigInt phần nghìn.
 *
 * @param {string | number | null | undefined} raw
 * @param {{ allowZero?: boolean }} [options]
 * @returns {
 *   | { ok: true, canonical: string, milli: bigint }
 *   | { ok: false, reason: 'empty' | 'thousands_separator' | 'too_many_decimals' | 'non_positive' | 'invalid', message: string }
 * }
 */
export function parseQuantityInput(raw, { allowZero = false } = {}) {
  const trimmed = String(raw ?? '').trim()
  if (trimmed === '') {
    return {
      ok: false,
      reason: 'empty',
      message: 'Vui lòng nhập khối lượng hợp lệ.',
    }
  }

  // Không cho phép dấu âm hoặc ký tự khác số, dấu chấm, dấu phẩy
  if (!/^[0-9.,]+$/.test(trimmed)) {
    return {
      ok: false,
      reason: 'invalid',
      message: 'Khối lượng không hợp lệ. Vui lòng nhập số dương (tối đa 3 chữ số thập phân).',
    }
  }

  const dotCount = (trimmed.match(/\./g) || []).length
  const commaCount = (trimmed.match(/,/g) || []).length

  // Nhiều hơn 1 dấu chấm (VD "1.250.000") hoặc kết hợp cả chấm và phẩy (VD "1.250,5") -> mẫu ngăn cách hàng nghìn
  if (dotCount > 1 || (dotCount >= 1 && commaCount >= 1)) {
    return {
      ok: false,
      reason: 'thousands_separator',
      message: QUANTITY_THOUSANDS_SEPARATOR_ERROR,
    }
  }

  // Đúng 1 dấu chấm và có phần nguyên >= 1 theo sau đúng 3 chữ số (VD "1.250", "12.500", "52.000") -> không đoán
  if (dotCount === 1 && commaCount === 0 && /^[1-9]\d*\.\d{3}$/.test(trimmed)) {
    return {
      ok: false,
      reason: 'thousands_separator',
      message: QUANTITY_THOUSANDS_SEPARATOR_ERROR,
    }
  }

  // Nhiều hơn 1 dấu phẩy hoặc không có chữ số hợp lệ hai bên dấu thập phân
  if (commaCount > 1) {
    return {
      ok: false,
      reason: 'invalid',
      message: 'Khối lượng không hợp lệ. Vui lòng nhập số dương (tối đa 3 chữ số thập phân).',
    }
  }

  const normalizedSep = trimmed.replace(',', '.')
  if (!/^\d+(?:\.\d+)?$/.test(normalizedSep)) {
    return {
      ok: false,
      reason: 'invalid',
      message: 'Khối lượng không hợp lệ. Vui lòng nhập số dương (tối đa 3 chữ số thập phân).',
    }
  }

  const [rawInt, rawFrac = ''] = normalizedSep.split('.')
  if (rawFrac.length > MAX_FRACTION_DIGITS) {
    return {
      ok: false,
      reason: 'too_many_decimals',
      message: 'Khối lượng chỉ được nhập tối đa 3 chữ số thập phân (ví dụ 52,5 hoặc 12,345).',
    }
  }

  const intPart = rawInt.replace(/^0+(?=\d)/, '') || '0'
  if (intPart.length > MAX_INTEGER_DIGITS) {
    return {
      ok: false,
      reason: 'invalid',
      message: 'Khối lượng vượt quá giới hạn cho phép (tối đa 9 chữ số phần nguyên).',
    }
  }

  const paddedFrac = rawFrac.padEnd(3, '0')
  const milli = BigInt(intPart) * 1000n + BigInt(paddedFrac)

  if (!allowZero && milli <= 0n) {
    return {
      ok: false,
      reason: 'non_positive',
      message: 'Khối lượng phải lớn hơn 0.',
    }
  }

  const trimmedFrac = rawFrac.replace(/0+$/, '')
  const canonical = trimmedFrac ? `${intPart}.${trimmedFrac}` : intPart

  return { ok: true, canonical, milli }
}

/**
 * Chuyển chuỗi DECIMAL(12,3) chuẩn dấu chấm (từ API) hoặc chuỗi người dùng dùng dấu phẩy sang BigInt phần nghìn.
 * Không dùng float. Trả null nếu sai định dạng.
 * @param {string | number | null | undefined} raw
 * @returns {bigint | null}
 */
export function parseDecimalToMilli(raw) {
  if (raw === null || raw === undefined) {
    return null
  }
  const trimmed = String(raw).trim()
  if (trimmed === '') {
    return null
  }
  const normalizedSep = trimmed.replace(',', '.')
  if (!/^\d{1,9}(?:\.\d{1,3})?$/.test(normalizedSep)) {
    return null
  }
  const [rawInt, rawFrac = ''] = normalizedSep.split('.')
  const intPart = rawInt.replace(/^0+(?=\d)/, '') || '0'
  const paddedFrac = rawFrac.padEnd(3, '0')
  return BigInt(intPart) * 1000n + BigInt(paddedFrac)
}

/**
 * Tính và định dạng chênh lệch khối lượng (VD "+2,5 kg", "-5 kg", "0 kg", "+1.250,25 kg") bằng BigInt.
 * @param {string | number | null | undefined} actualRaw
 * @param {string | number | null | undefined} baseRaw
 * @returns {string}
 */
export function formatQuantityDiffKg(actualRaw, baseRaw) {
  const actual = parseDecimalToMilli(actualRaw)
  const base = parseDecimalToMilli(baseRaw)
  if (actual === null || base === null) {
    return '—'
  }
  const diff = actual - base
  if (diff === 0n) {
    return '0 kg'
  }
  const sign = diff > 0n ? '+' : '-'
  const abs = diff < 0n ? -diff : diff
  const decimalStr = `${abs / 1000n}.${String(abs % 1000n).padStart(3, '0')}`
  return `${sign}${formatQuantityKg(decimalStr)}`
}

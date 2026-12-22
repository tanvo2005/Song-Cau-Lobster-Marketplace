import { describe, expect, it } from 'vitest'
import {
  QUANTITY_THOUSANDS_SEPARATOR_ERROR,
  formatQuantityDiffKg,
  formatQuantityForInput,
  formatQuantityKg,
  formatQuantityNumber,
  parseDecimalToMilli,
  parseQuantityInput,
} from '../quantityFormat'

describe('quantityFormat (Vietnamese kg display & input parsing without float)', () => {
  describe('formatQuantityNumber & formatQuantityKg', () => {
    const cases = [
      ['52.000', '52', '52 kg'],
      ['52.500', '52,5', '52,5 kg'],
      ['0.250', '0,25', '0,25 kg'],
      ['1250.000', '1.250', '1.250 kg'],
      ['1250.5', '1.250,5', '1.250,5 kg'],
      ['1250.500', '1.250,5', '1.250,5 kg'],
      ['12.345', '12,345', '12,345 kg'],
      ['0.001', '0,001', '0,001 kg'],
      ['999999999.999', '999.999.999,999', '999.999.999,999 kg'],
      ['0.000', '0', '0 kg'],
      ['0', '0', '0 kg'],
      ['00052.100', '52,1', '52,1 kg'],
      [52, '52', '52 kg'],
      [1250.5, '1.250,5', '1.250,5 kg'],
    ]

    it.each(cases)('formats %s -> %s / %s', (input, expectedNum, expectedKg) => {
      expect(formatQuantityNumber(input)).toBe(expectedNum)
      expect(formatQuantityKg(input)).toBe(expectedKg)
    })

    it.each([null, undefined, '', '   ', 'abc', '-5', '-0.500', NaN, Infinity, '12.34.56'])(
      'returns em-dash for invalid/empty input (%p) without printing NaN',
      (invalid) => {
        expect(formatQuantityNumber(invalid)).toBe('—')
        expect(formatQuantityKg(invalid)).toBe('—')
      },
    )
  })

  describe('formatQuantityForInput (prefill on edit without thousands dots)', () => {
    it.each([
      ['52.000', '52'],
      ['52.500', '52,5'],
      ['0.250', '0,25'],
      ['1250.000', '1250'],
      ['1250.500', '1250,5'],
      ['12.345', '12,345'],
      ['0.000', '0'],
      ['', ''],
      [null, ''],
      [undefined, ''],
    ])('formats %p for edit input as %p', (raw, expected) => {
      expect(formatQuantityForInput(raw)).toBe(expected)
    })
  })

  describe('parseQuantityInput (comma/dot decimal + thousands separator guard)', () => {
    it.each([
      ['52', '52', 52000n],
      ['52,5', '52.5', 52500n],
      ['52.5', '52.5', 52500n],
      ['52,500', '52.5', 52500n],
      ['0,25', '0.25', 250n],
      ['0.250', '0.25', 250n],
      ['0.001', '0.001', 1n],
      ['0,001', '0.001', 1n],
      ['12,345', '12.345', 12345n],
      ['1250', '1250', 1250000n],
      ['1250,5', '1250.5', 1250500n],
      ['1250.5', '1250.5', 1250500n],
      ['999999999,999', '999999999.999', 999999999999n],
    ])('accepts valid input %p -> canonical %p (%p milli)', (raw, canonical, milli) => {
      const res = parseQuantityInput(raw)
      expect(res.ok).toBe(true)
      expect(res.canonical).toBe(canonical)
      expect(res.milli).toBe(milli)
    })

    it.each(['1.250', '12.500', '1.250.000', '52.000', '12.345', '100.000'])(
      'rejects thousands-separator-like dot pattern %p without guessing',
      (raw) => {
        const res = parseQuantityInput(raw)
        expect(res.ok).toBe(false)
        expect(res.reason).toBe('thousands_separator')
        expect(res.message).toBe(QUANTITY_THOUSANDS_SEPARATOR_ERROR)
      },
    )

    it.each(['12,3456', '12.3456', '0,0001'])('rejects more than 3 decimal places (%p)', (raw) => {
      const res = parseQuantityInput(raw)
      expect(res.ok).toBe(false)
      expect(res.reason).toBe('too_many_decimals')
    })

    it('rejects zero by default and allows zero when allowZero=true', () => {
      expect(parseQuantityInput('0').ok).toBe(false)
      expect(parseQuantityInput('0,0').ok).toBe(false)
      const zeroAllowed = parseQuantityInput('0', { allowZero: true })
      expect(zeroAllowed.ok).toBe(true)
      expect(zeroAllowed.canonical).toBe('0')
      expect(zeroAllowed.milli).toBe(0n)
    })

    it.each(['', '   ', 'abc', '-5', '1,2,3', '1000000000'])('rejects empty or invalid (%p)', (raw) => {
      const res = parseQuantityInput(raw)
      expect(res.ok).toBe(false)
    })
  })

  describe('parseDecimalToMilli & formatQuantityDiffKg', () => {
    it('parses both canonical dot and user comma strings into exact BigInt milli', () => {
      expect(parseDecimalToMilli('52.000')).toBe(52000n)
      expect(parseDecimalToMilli('52,5')).toBe(52500n)
      expect(parseDecimalToMilli('999999999.999')).toBe(999999999999n)
      expect(parseDecimalToMilli('invalid')).toBeNull()
    })

    it('formats signed weight differences in Vietnamese style', () => {
      expect(formatQuantityDiffKg('54.500', '52.000')).toBe('+2,5 kg')
      expect(formatQuantityDiffKg('47.000', '52.000')).toBe('-5 kg')
      expect(formatQuantityDiffKg('52.000', '52.000')).toBe('0 kg')
      expect(formatQuantityDiffKg('1302.250', '52.000')).toBe('+1.250,25 kg')
      expect(formatQuantityDiffKg('bad', '52.000')).toBe('—')
    })
  })
})

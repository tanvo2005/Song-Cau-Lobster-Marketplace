import { useEffect, useState } from 'react'
import { formatQuantityKg, parseDecimalToMilli } from '../quantityFormat'

const DEFAULT_DURATION_MS = 1200
const PROGRESS_SCALE = 10000

/**
 * Định dạng số nguyên không âm theo nhóm hàng nghìn kiểu Việt Nam (dấu chấm).
 * @param {number | bigint} value
 * @returns {string}
 */
export function formatIntegerVi(value) {
  const raw = typeof value === 'bigint' ? value.toString() : String(Math.max(0, Math.trunc(value || 0)))
  return raw.length >= 4 ? raw.replace(/\B(?=(\d{3})+(?!\d))/g, '.') : raw
}

function easeOutCubic(progress) {
  return 1 - Math.pow(1 - progress, 3)
}

function resolveTargetParts(mode, target) {
  if (mode === 'quantity_kg') {
    const finalText = formatQuantityKg(target)
    const milli = parseDecimalToMilli(target)
    const intTarget = milli !== null && milli > 0n ? milli / 1000n : 0n
    return { finalText, intTarget }
  }

  const safeInt =
    typeof target === 'bigint'
      ? target < 0n
        ? 0n
        : target
      : BigInt(Math.max(0, Math.trunc(Number(target) || 0)))

  return {
    finalText: formatIntegerVi(safeInt),
    intTarget: safeInt,
  }
}

function formatIntermediateValue(mode, currentInt) {
  const grouped = formatIntegerVi(currentInt)
  return mode === 'quantity_kg' ? `${grouped} kg` : grouped
}

/**
 * Animated number counter powered by `requestAnimationFrame` + cubic ease-out (<= 1200ms).
 * - For `mode="quantity_kg"`, animates ONLY the integer kg part using BigInt math (no float)
 *   and renders the exact string from `formatQuantityKg()` upon completion.
 * - When `immediate` is true (e.g. `prefers-reduced-motion: reduce`), skips `rAF` and returns
 *   the exact final formatted string immediately.
 *
 * @param {{
 *   mode?: 'integer' | 'quantity_kg',
 *   target: number | string | bigint,
 *   active?: boolean,
 *   immediate?: boolean,
 *   duration?: number,
 * }} options
 * @returns {string}
 */
export function useCountUp({
  mode = 'integer',
  target,
  active = false,
  immediate = false,
  duration = DEFAULT_DURATION_MS,
}) {
  const { finalText, intTarget } = resolveTargetParts(mode, target)
  const clampedDuration = Math.min(Math.max(Number(duration) || DEFAULT_DURATION_MS, 100), DEFAULT_DURATION_MS)
  const skipAnimation = immediate || intTarget === 0n

  const [displayText, setDisplayText] = useState(() =>
    skipAnimation ? finalText : formatIntermediateValue(mode, 0n),
  )

  useEffect(() => {
    if (skipAnimation) {
      setDisplayText(finalText)
      return undefined
    }

    if (!active) {
      setDisplayText(formatIntermediateValue(mode, 0n))
      return undefined
    }

    if (typeof window === 'undefined' || typeof window.requestAnimationFrame !== 'function') {
      setDisplayText(finalText)
      return undefined
    }

    let rafId = null
    let startTime = null

    const step = (timestamp) => {
      const now = typeof timestamp === 'number' ? timestamp : performance.now()
      if (startTime === null) {
        startTime = now
      }

      const elapsed = Math.max(0, now - startTime)
      const rawProgress = Math.min(1, elapsed / clampedDuration)

      if (rawProgress >= 1) {
        setDisplayText(finalText)
        return
      }

      const easedScaled = BigInt(Math.round(easeOutCubic(rawProgress) * PROGRESS_SCALE))
      const currentInt = (intTarget * easedScaled) / BigInt(PROGRESS_SCALE)
      setDisplayText(formatIntermediateValue(mode, currentInt))
      rafId = window.requestAnimationFrame(step)
    }

    rafId = window.requestAnimationFrame(step)

    return () => {
      if (rafId !== null && typeof window.cancelAnimationFrame === 'function') {
        window.cancelAnimationFrame(rafId)
      }
    }
  }, [active, clampedDuration, finalText, intTarget, mode, skipAnimation])

  return displayText
}

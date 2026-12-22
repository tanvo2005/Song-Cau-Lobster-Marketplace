import { useEffect, useState } from 'react'

const REDUCED_MOTION_QUERY = '(prefers-reduced-motion: reduce)'

function readReducedMotionPreference() {
  if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
    return false
  }

  try {
    return Boolean(window.matchMedia(REDUCED_MOTION_QUERY).matches)
  } catch {
    return false
  }
}

/**
 * Tracks the user's `prefers-reduced-motion: reduce` setting dynamically.
 * Falls back safely to `false` when `window.matchMedia` is unavailable.
 * @returns {boolean}
 */
export function useReducedMotion() {
  const [reduced, setReduced] = useState(readReducedMotionPreference)

  useEffect(() => {
    if (typeof window === 'undefined' || typeof window.matchMedia !== 'function') {
      return undefined
    }

    let mediaQueryList
    try {
      mediaQueryList = window.matchMedia(REDUCED_MOTION_QUERY)
    } catch {
      return undefined
    }

    setReduced(Boolean(mediaQueryList.matches))

    const handleChange = (event) => {
      setReduced(Boolean(event.matches))
    }

    if (typeof mediaQueryList.addEventListener === 'function') {
      mediaQueryList.addEventListener('change', handleChange)
      return () => mediaQueryList.removeEventListener('change', handleChange)
    }

    if (typeof mediaQueryList.addListener === 'function') {
      mediaQueryList.addListener(handleChange)
      return () => mediaQueryList.removeListener(handleChange)
    }

    return undefined
  }, [])

  return reduced
}

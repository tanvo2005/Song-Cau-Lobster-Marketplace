import { useLayoutEffect, useState } from 'react'
import { observeOnce } from './sharedObserver'
import { useReducedMotion } from './useReducedMotion'

function isAlreadyInViewport(node) {
  if (typeof window === 'undefined' || typeof node.getBoundingClientRect !== 'function') {
    return false
  }

  const rect = node.getBoundingClientRect()
  const viewportHeight = window.innerHeight || document.documentElement.clientHeight || 0
  if (rect.height <= 0 || viewportHeight <= 0) {
    return false
  }

  return rect.top < viewportHeight && rect.bottom > 0
}

/**
 * Progressively enhanced one-shot viewport reveal hook.
 * Returns `'idle'` (visible, no transition) when IntersectionObserver is missing,
 * `prefers-reduced-motion: reduce` is active, an error occurs, or the element is
 * already visible in the initial viewport (preventing hidden-then-visible flashes).
 *
 * @param {import('react').RefObject<Element | null>} ref
 * @param {{ threshold?: number, rootMargin?: string, enabled?: boolean }} [options]
 * @returns {{ motionState: 'idle' | 'hidden' | 'visible', reducedMotion: boolean }}
 */
export function useInView(ref, options = {}) {
  const { threshold, rootMargin, enabled = true } = options
  const reducedMotion = useReducedMotion()
  const [motionState, setMotionState] = useState('idle')

  useLayoutEffect(() => {
    const node = ref.current

    if (
      !enabled ||
      reducedMotion ||
      !node ||
      typeof IntersectionObserver !== 'function'
    ) {
      setMotionState('idle')
      return undefined
    }

    if (isAlreadyInViewport(node)) {
      setMotionState('idle')
      return undefined
    }

    let unsubscribe = null
    try {
      unsubscribe = observeOnce(
        node,
        () => {
          setMotionState('visible')
        },
        { threshold, rootMargin },
      )
      setMotionState('hidden')
    } catch {
      setMotionState('idle')
      return undefined
    }

    return () => {
      if (unsubscribe) {
        unsubscribe()
      }
    }
  }, [enabled, reducedMotion, ref, rootMargin, threshold])

  return { motionState, reducedMotion }
}

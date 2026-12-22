const DEFAULT_THRESHOLD = 0.12
const DEFAULT_ROOT_MARGIN = '0px 0px -40px 0px'

const observerPool = new Map()

function buildPoolKey(threshold, rootMargin) {
  return `${threshold}|${rootMargin}`
}

function getOrCreateObserverEntry(threshold, rootMargin) {
  const key = buildPoolKey(threshold, rootMargin)
  if (observerPool.has(key)) {
    return observerPool.get(key)
  }

  const callbacks = new Map()
  const observer = new IntersectionObserver(
    (entries) => {
      for (const entry of entries) {
        if (!entry.isIntersecting) {
          continue
        }
        const callback = callbacks.get(entry.target)
        if (callback) {
          callbacks.delete(entry.target)
          observer.unobserve(entry.target)
          callback(entry)
        }
      }
    },
    { threshold, rootMargin },
  )

  const poolEntry = { observer, callbacks }
  observerPool.set(key, poolEntry)
  return poolEntry
}

/**
 * Subscribes an element to a single shared IntersectionObserver instance.
 * Automatically unobserves after the element intersects once.
 * @param {Element} element
 * @param {() => void} onEnter
 * @param {{ threshold?: number, rootMargin?: string }} [options]
 * @returns {() => void}
 */
export function observeOnce(element, onEnter, options = {}) {
  const threshold = options.threshold ?? DEFAULT_THRESHOLD
  const rootMargin = options.rootMargin ?? DEFAULT_ROOT_MARGIN

  const poolEntry = getOrCreateObserverEntry(threshold, rootMargin)
  poolEntry.callbacks.set(element, onEnter)
  poolEntry.observer.observe(element)

  return () => {
    poolEntry.callbacks.delete(element)
    poolEntry.observer.unobserve(element)
  }
}

/**
 * Clears cached shared observers between unit tests.
 */
export function resetSharedObserversForTests() {
  for (const { observer, callbacks } of observerPool.values()) {
    callbacks.clear()
    observer.disconnect()
  }
  observerPool.clear()
}

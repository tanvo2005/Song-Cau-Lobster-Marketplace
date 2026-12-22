import fs from 'node:fs'
import path from 'node:path'
import { fileURLToPath } from 'node:url'
import { act, render, screen } from '@testing-library/react'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { Reveal, resetSharedObserversForTests, useReducedMotion } from '../index'

const __dirname = path.dirname(fileURLToPath(import.meta.url))
const INDEX_CSS_PATH = path.resolve(__dirname, '../../../index.css')
const MOTION_CSS_PATH = path.resolve(__dirname, '../motion.css')

function ReducedMotionProbe() {
  const reduced = useReducedMotion()
  return <output data-testid="reduced-motion">{String(reduced)}</output>
}

function createMatchMediaMock(initialMatches) {
  const listeners = new Set()
  const mediaQueryList = {
    matches: initialMatches,
    media: '(prefers-reduced-motion: reduce)',
    addEventListener: vi.fn((event, handler) => {
      if (event === 'change') {
        listeners.add(handler)
      }
    }),
    removeEventListener: vi.fn((event, handler) => {
      if (event === 'change') {
        listeners.delete(handler)
      }
    }),
    triggerChange(nextMatches) {
      mediaQueryList.matches = nextMatches
      listeners.forEach((handler) => handler({ matches: nextMatches }))
    },
  }
  return mediaQueryList
}

describe('motion system (Slice B1)', () => {
  const originalMatchMedia = window.matchMedia
  const originalIntersectionObserver = globalThis.IntersectionObserver

  beforeEach(() => {
    resetSharedObserversForTests()
    vi.restoreAllMocks()
  })

  afterEach(() => {
    resetSharedObserversForTests()
    window.matchMedia = originalMatchMedia
    globalThis.IntersectionObserver = originalIntersectionObserver
  })

  describe('useReducedMotion', () => {
    it('reads initial prefers-reduced-motion value and updates on media change', () => {
      const mql = createMatchMediaMock(false)
      window.matchMedia = vi.fn().mockReturnValue(mql)

      render(<ReducedMotionProbe />)
      expect(screen.getByTestId('reduced-motion')).toHaveTextContent('false')

      act(() => {
        mql.triggerChange(true)
      })
      expect(screen.getByTestId('reduced-motion')).toHaveTextContent('true')
    })

    it('falls back to false when matchMedia is unavailable', () => {
      window.matchMedia = undefined
      render(<ReducedMotionProbe />)
      expect(screen.getByTestId('reduced-motion')).toHaveTextContent('false')
    })
  })

  describe('Reveal & progressive enhancement', () => {
    it('keeps content visible (idle) when IntersectionObserver is unavailable', () => {
      window.matchMedia = vi.fn().mockReturnValue(createMatchMediaMock(false))
      globalThis.IntersectionObserver = undefined

      render(
        <Reveal data-testid="reveal-no-io">
          <p>Nội dung luôn hiển thị</p>
        </Reveal>,
      )

      expect(screen.getByTestId('reveal-no-io')).toHaveAttribute('data-motion-state', 'idle')
      expect(screen.getByText('Nội dung luôn hiển thị')).toBeVisible()
    })

    it('keeps content visible (idle) and skips observer when prefers-reduced-motion is reduce', () => {
      window.matchMedia = vi.fn().mockReturnValue(createMatchMediaMock(true))
      const ioSpy = vi.fn()
      globalThis.IntersectionObserver = ioSpy

      render(
        <Reveal data-testid="reveal-reduced">
          <p>Không chuyển động</p>
        </Reveal>,
      )

      expect(screen.getByTestId('reveal-reduced')).toHaveAttribute('data-motion-state', 'idle')
      expect(ioSpy).not.toHaveBeenCalled()
    })

    it('does not flash hidden when the element is already inside the viewport on initial load', () => {
      window.matchMedia = vi.fn().mockReturnValue(createMatchMediaMock(false))
      const observeSpy = vi.fn()
      globalThis.IntersectionObserver = vi.fn(function MockIO() {
        this.observe = observeSpy
        this.unobserve = vi.fn()
        this.disconnect = vi.fn()
      })

      vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
        top: 120,
        bottom: 320,
        left: 0,
        right: 400,
        width: 400,
        height: 200,
        x: 0,
        y: 120,
        toJSON: () => ({}),
      })

      render(
        <Reveal data-testid="reveal-in-viewport">
          <p>Đã nằm trong khung nhìn</p>
        </Reveal>,
      )

      expect(screen.getByTestId('reveal-in-viewport')).not.toHaveAttribute('data-motion-state', 'hidden')
      expect(observeSpy).not.toHaveBeenCalled()
    })

    it('hides below-the-fold element until intersection, reveals once, unobserves, and shares one observer', () => {
      window.matchMedia = vi.fn().mockReturnValue(createMatchMediaMock(false))

      const observerInstances = []
      globalThis.IntersectionObserver = vi.fn(function MockIO(callback, options) {
        this.callback = callback
        this.options = options
        this.observed = new Set()
        this.observe = vi.fn((el) => this.observed.add(el))
        this.unobserve = vi.fn((el) => this.observed.delete(el))
        this.disconnect = vi.fn(() => this.observed.clear())
        observerInstances.push(this)
      })

      vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
        top: 1600,
        bottom: 1900,
        left: 0,
        right: 400,
        width: 400,
        height: 300,
        x: 0,
        y: 1600,
        toJSON: () => ({}),
      })

      render(
        <>
          <Reveal data-testid="reveal-first" staggerIndex={1}>
            <h2>Tiêu đề 1</h2>
          </Reveal>
          <Reveal as="ul" variant="stagger" data-testid="reveal-second">
            <li>Mục A</li>
          </Reveal>
        </>,
      )

      const first = screen.getByTestId('reveal-first')
      const second = screen.getByTestId('reveal-second')

      expect(observerInstances).toHaveLength(1)
      expect(first).toHaveAttribute('data-motion-state', 'hidden')
      expect(first.style.getPropertyValue('--stagger-index')).toBe('1')
      expect(second).toHaveClass('motion-stagger')
      expect(second).toHaveAttribute('data-motion-state', 'hidden')

      act(() => {
        observerInstances[0].callback([{ target: first, isIntersecting: true }], observerInstances[0])
      })

      expect(first).toHaveAttribute('data-motion-state', 'visible')
      expect(observerInstances[0].unobserve).toHaveBeenCalledWith(first)

      // Leaving viewport afterwards must never hide the element again.
      act(() => {
        observerInstances[0].callback([{ target: first, isIntersecting: false }], observerInstances[0])
      })
      expect(first).toHaveAttribute('data-motion-state', 'visible')
    })

    it('falls back to idle (visible) if IntersectionObserver throws at runtime', () => {
      window.matchMedia = vi.fn().mockReturnValue(createMatchMediaMock(false))
      globalThis.IntersectionObserver = vi.fn(() => {
        throw new Error('Observer unsupported')
      })

      vi.spyOn(HTMLElement.prototype, 'getBoundingClientRect').mockReturnValue({
        top: 1600,
        bottom: 1900,
        left: 0,
        right: 400,
        width: 400,
        height: 300,
        x: 0,
        y: 1600,
        toJSON: () => ({}),
      })

      render(
        <Reveal data-testid="reveal-error-safe">
          <p>An toàn khi lỗi JS</p>
        </Reveal>,
      )

      expect(screen.getByTestId('reveal-error-safe')).toHaveAttribute('data-motion-state', 'idle')
    })
  })

  describe('CSS motion tokens and safety contract', () => {
    it('defines all required motion tokens in src/index.css', () => {
      const css = fs.readFileSync(INDEX_CSS_PATH, 'utf8')
      const requiredTokens = [
        '--motion-duration-hover',
        '--motion-duration-zoom',
        '--motion-duration-reveal',
        '--motion-duration-hero-image',
        '--motion-count-duration',
        '--motion-ease-out',
        '--motion-distance-y',
        '--motion-stagger-step',
        '--motion-zoom-scale',
      ]

      for (const token of requiredTokens) {
        expect(css).toContain(token)
      }
    })

    it('enforces no opacity: 0 on hero image, hover media query guard, reduced motion guard, and zero !important in motion.css', () => {
      expect(fs.existsSync(MOTION_CSS_PATH)).toBe(true)
      const motionCss = fs.readFileSync(MOTION_CSS_PATH, 'utf8')

      expect(motionCss).not.toMatch(/!important/i)
      expect(motionCss).toMatch(/@media\s*\(hover:\s*hover\)\s*and\s*\(pointer:\s*fine\)/)
      expect(motionCss).toMatch(/@media\s*\(prefers-reduced-motion:\s*reduce\)/)

      // Ensure hero image reveal keyframes never hide the LCP image with opacity: 0
      const heroKeyframesMatch = motionCss.match(/@keyframes\s+motion-hero-image-reveal\s*\{[\s\S]*?\n\}/)
      expect(heroKeyframesMatch).not.toBeNull()
      expect(heroKeyframesMatch[0]).not.toMatch(/opacity\s*:\s*0\b/)
    })
  })
})

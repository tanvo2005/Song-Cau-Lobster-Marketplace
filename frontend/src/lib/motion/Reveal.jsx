import { useRef } from 'react'
import { useInView } from './useInView'

/**
 * Progressively enhanced scroll-reveal wrapper.
 * Supports `variant="fade-up"` (default) and `variant="stagger"` (animates direct children
 * using their `--stagger-index` CSS custom property).
 *
 * @param {{
 *   as?: keyof JSX.IntrinsicElements,
 *   variant?: 'fade-up' | 'stagger',
 *   staggerIndex?: number,
 *   threshold?: number,
 *   rootMargin?: string,
 *   enabled?: boolean,
 *   className?: string,
 *   style?: import('react').CSSProperties,
 *   children?: import('react').ReactNode,
 *   [key: string]: any,
 * }} props
 */
export function Reveal({
  as: Component = 'div',
  variant = 'fade-up',
  staggerIndex,
  threshold,
  rootMargin,
  enabled = true,
  className = '',
  style,
  children,
  ...rest
}) {
  const elementRef = useRef(null)
  const { motionState } = useInView(elementRef, { threshold, rootMargin, enabled })

  const variantClass = variant === 'stagger' ? 'motion-stagger' : 'motion-reveal'
  const mergedClassName = className ? `${variantClass} ${className}` : variantClass
  const mergedStyle =
    staggerIndex !== undefined
      ? { ...style, '--stagger-index': staggerIndex }
      : style

  return (
    <Component
      ref={elementRef}
      className={mergedClassName}
      style={mergedStyle}
      data-motion-state={motionState}
      {...rest}
    >
      {children}
    </Component>
  )
}

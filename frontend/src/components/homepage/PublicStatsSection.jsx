import { useEffect, useRef, useState } from 'react'
import { Anchor, Package, Users } from 'lucide-react'
import { homepageContent } from '../../content/homepageContent'
import { fetchPublicStats } from '../../features/discovery/api/discoveryApi'
import { formatQuantityKg, parseDecimalToMilli } from '../../lib/quantityFormat'
import { Reveal, formatIntegerVi, useCountUp, useInView } from '../../lib/motion'

const IDLE_FALLBACK_DELAY_MS = 120

const statIcons = {
  users: Users,
  anchor: Anchor,
  package: Package,
}

function resolveMinFarms(overrideValue) {
  const raw = overrideValue ?? import.meta.env.VITE_PUBLIC_STATS_MIN_FARMS
  const parsed = Number.parseInt(String(raw ?? '0'), 10)
  return Number.isFinite(parsed) && parsed > 0 ? parsed : 0
}

function shouldDisplayStats(stats, minFarms) {
  if (!stats) {
    return false
  }

  const openMilli = parseDecimalToMilli(stats.open_supply_quantity_kg) ?? 0n
  const allZero = stats.farms_count === 0 && stats.rafts_count === 0 && openMilli === 0n
  if (allZero) {
    return false
  }

  return stats.farms_count >= minFarms
}

function formatFinalStatText(mode, value) {
  return mode === 'quantity_kg' ? formatQuantityKg(value) : formatIntegerVi(value)
}

function StatMetricCard({ iconKey, label, mode, target, active, immediate, staggerIndex }) {
  const Icon = statIcons[iconKey]
  const finalText = formatFinalStatText(mode, target)
  const animatedText = useCountUp({ mode, target, active, immediate })

  return (
    <li className="public-stats__card" style={{ '--stagger-index': staggerIndex }}>
      <div className="public-stats__card-head">
        <span className="public-stats__icon" aria-hidden="true">
          <Icon size={20} aria-hidden="true" focusable="false" />
        </span>
        <span className="public-stats__label">{label}</span>
      </div>
      <p className="public-stats__figure">
        <span className="sr-only">{finalText}</span>
        <span className="public-stats__value" aria-hidden="true">
          {animatedText}
        </span>
      </p>
    </li>
  )
}

function PublicStatsGrid({ stats }) {
  const { publicStats } = homepageContent
  const gridRef = useRef(null)
  const { motionState, reducedMotion } = useInView(gridRef)
  const isImmediate = reducedMotion || motionState === 'idle'
  const isActive = motionState === 'visible'

  return (
    <ul
      ref={gridRef}
      className="motion-stagger public-stats__grid"
      data-motion-state={motionState}
    >
      {publicStats.items.map((item, index) => (
        <StatMetricCard
          key={item.key}
          iconKey={item.icon}
          label={item.label}
          mode={item.mode}
          target={stats[item.key]}
          active={isActive}
          immediate={isImmediate}
          staggerIndex={index}
        />
      ))}
    </ul>
  )
}

function PublicStatsSection({ minFarmsOverride }) {
  const { publicStats } = homepageContent
  const minFarms = resolveMinFarms(minFarmsOverride)
  const [stats, setStats] = useState(null)

  useEffect(() => {
    const controller = new AbortController()
    let active = true
    let idleId = null
    let timeoutId = null

    const loadStats = () => {
      fetchPublicStats({ signal: controller.signal })
        .then((result) => {
          if (active && shouldDisplayStats(result, minFarms)) {
            setStats(result)
          }
        })
        .catch(() => {
          // Ẩn khối im lặng khi gặp 429 hoặc lỗi mạng; không thử lại dồn dập.
        })
    }

    if (typeof window !== 'undefined' && typeof window.requestIdleCallback === 'function') {
      idleId = window.requestIdleCallback(loadStats, { timeout: 1500 })
    } else {
      timeoutId = window.setTimeout(loadStats, IDLE_FALLBACK_DELAY_MS)
    }

    return () => {
      active = false
      controller.abort()
      if (idleId !== null && typeof window !== 'undefined' && typeof window.cancelIdleCallback === 'function') {
        window.cancelIdleCallback(idleId)
      }
      if (timeoutId !== null) {
        window.clearTimeout(timeoutId)
      }
    }
  }, [minFarms])

  if (!stats) {
    return null
  }

  return (
    <section
      className="public-stats-section"
      id={publicStats.id}
      aria-labelledby="public-stats-heading"
    >
      <div className="page-container">
        <Reveal className="section-intro public-stats__intro">
          <div>
            <h2 className="section-title" id="public-stats-heading">
              {publicStats.headingStart}{' '}
              <em>{publicStats.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{publicStats.description}</p>
        </Reveal>

        <PublicStatsGrid stats={stats} />
      </div>
    </section>
  )
}

export default PublicStatsSection

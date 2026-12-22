import { useEffect, useState } from 'react'
import { ArrowRight, MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ErrorState } from '../feedback'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'
import '../../features/farm/farm.css'
import '../../features/discovery/styles/discovery.css'
import { AreaMapPanel, fetchPublicMapAreas } from '../../features/discovery'

function FarmingMapSection() {
  const { mapSection } = homepageContent
  const [areas, setAreas] = useState([])
  const [selectedAreaId, setSelectedAreaId] = useState(null)
  const [status, setStatus] = useState('loading')
  const [errorMessage, setErrorMessage] = useState('')
  const [reloadTick, setReloadTick] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    setStatus('loading')
    setErrorMessage('')

    fetchPublicMapAreas({ signal: controller.signal })
      .then((result) => {
        if (!active) {
          return
        }
        setAreas(result.items)
        setStatus(result.items.length > 0 ? 'data' : 'empty')
      })
      .catch((error) => {
        if (!active || error?.name === 'AbortError') {
          return
        }
        setErrorMessage(error?.message || 'Không thể tải dữ liệu khu vực vùng nuôi.')
        setStatus('error')
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [reloadTick])

  return (
    <section className="home-map-section" id={mapSection.id} aria-labelledby="home-map-heading">
      <div className="page-container">
        <Reveal className="section-intro home-map-section__intro">
          <div>
            <h2 className="section-title" id="home-map-heading">
              {mapSection.headingStart}{' '}
              <em>{mapSection.headingHighlight}</em>{' '}
              {mapSection.headingEnd}
            </h2>
          </div>
          <p className="section-intro__description">{mapSection.introduction}</p>
        </Reveal>

        {status === 'loading' ? (
          <div
            className="map-page-skeleton"
            role="status"
            aria-label="Đang tải bản đồ vùng nuôi Sông Cầu"
            aria-live="polite"
          >
            <div className="map-page-skeleton__canvas" aria-hidden="true" />
            <div className="map-page-skeleton__list" aria-hidden="true">
              <div className="discovery-skeleton__line" />
              <div className="discovery-skeleton__line discovery-skeleton__line--short" />
            </div>
          </div>
        ) : null}

        {status === 'error' ? (
          <ErrorState
            title="Không thể tải bản đồ vùng nuôi"
            message={errorMessage}
            onRetry={() => setReloadTick((tick) => tick + 1)}
            retryLabel="Thử lại"
          />
        ) : null}

        {status === 'empty' ? (
          <p className="supply-empty" role="status">
            {mapSection.emptyState}
          </p>
        ) : null}

        {status === 'data' ? (
          <div className="map-layout map-layout--home">
            <div className="map-layout__map">
              <AreaMapPanel
                areas={areas}
                selectedAreaId={selectedAreaId}
                onSelectArea={setSelectedAreaId}
                compact
              />
            </div>

            <div className="map-layout__list">
              <Reveal
                as="ul"
                variant="stagger"
                className="home-map-summary-list"
                aria-label="Tóm tắt khu vực vùng nuôi Sông Cầu"
              >
                {areas.map((area, index) => (
                  <li
                    key={area.id}
                    className="home-map-summary-item"
                    style={{ '--stagger-index': index }}
                  >
                    <div className="home-map-summary-item__info">
                      <MapPin size={16} aria-hidden="true" focusable="false" />
                      <span className="home-map-summary-item__name">{area.name}</span>
                    </div>
                    <span className="home-map-summary-item__count">
                      {area.open_listings_count} nguồn cung
                    </span>
                  </li>
                ))}
              </Reveal>

              <div className="home-map-section__actions">
                <Link className="detail-primary-cta" to="/ban-do">
                  <span>{mapSection.action}</span>
                  <ArrowRight size={16} aria-hidden="true" focusable="false" />
                </Link>
              </div>
            </div>
          </div>
        ) : null}
      </div>
    </section>
  )
}

export default FarmingMapSection

import { useEffect, useState } from 'react'
import { ArrowRight, MapPin } from 'lucide-react'
import { Link } from 'react-router-dom'
import { ErrorState } from '../../../components/feedback'
import '../../farm/farm.css'
import '../styles/discovery.css'
import { formatQuantityKg } from '../../supply/constants/supplyConstants'
import { fetchPublicMapAreas } from '../api/discoveryApi'
import { AreaMapPanel } from '../components/AreaMapPanel'

function FarmingAreaMapPage() {
  const [areas, setAreas] = useState([])
  const [meta, setMeta] = useState({
    location_precision: 'area_only',
    total_areas: 0,
    total_open_listings: 0,
  })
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
        setMeta(result.meta)
        setStatus(result.items.length > 0 ? 'data' : 'empty')
      })
      .catch((error) => {
        if (!active || error?.name === 'AbortError') {
          return
        }
        setErrorMessage(error?.message || 'Không thể tải dữ liệu bản đồ vùng nuôi. Vui lòng thử lại.')
        setStatus('error')
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [reloadTick])

  return (
    <div className="discovery-page">
      <div className="page-container">
        <nav className="discovery-breadcrumb" aria-label="Đường dẫn">
          <ol className="discovery-breadcrumb__list">
            <li>
              <Link className="discovery-breadcrumb__link" to="/">
                Trang chủ
              </Link>
            </li>
            <li aria-hidden="true">/</li>
            <li aria-current="page">Bản đồ vùng nuôi</li>
          </ol>
        </nav>

        <header className="discovery-header">
          <h1 className="discovery-header__title">
            Bản đồ <em>vùng nuôi</em> tôm hùm Sông Cầu
          </h1>
          <p className="discovery-header__lead">
            Theo dõi phân bố nguồn cung tôm hùm đang mở theo từng phường, xã tại Sông Cầu mà không công khai tọa độ chính xác của bè nuôi.
          </p>
        </header>

        {status === 'loading' ? (
          <div
            className="map-page-skeleton"
            role="status"
            aria-label="Đang tải dữ liệu bản đồ vùng nuôi"
            aria-live="polite"
          >
            <div className="map-page-skeleton__canvas" aria-hidden="true" />
            <div className="map-page-skeleton__list" aria-hidden="true">
              <div className="discovery-skeleton__line" />
              <div className="discovery-skeleton__line discovery-skeleton__line--short" />
              <div className="discovery-skeleton__line" />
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
          <section className="discovery-empty" role="status" aria-live="polite">
            <h2 className="discovery-empty__title">
              Chưa có khu vực nuôi trồng nào đang hoạt động
            </h2>
            <p className="discovery-empty__message">
              Danh sách các phường, xã tại Sông Cầu sẽ hiển thị tại đây ngay khi dữ liệu danh mục khu vực được kích hoạt.
            </p>
          </section>
        ) : null}

        {status === 'data' ? (
          <>
            <div className="discovery-meta-bar">
              <p className="discovery-meta-bar__count">
                Đang thống kê <strong>{meta.total_areas}</strong> khu vực ·{' '}
                <strong>{meta.total_open_listings}</strong> nguồn cung đang mở
              </p>
              <Link className="button button--small button--outline" to="/nguon-cung">
                <span>Xem toàn bộ nguồn cung</span>
                <ArrowRight size={16} aria-hidden="true" focusable="false" />
              </Link>
            </div>

            <div className="map-layout">
              <div className="map-layout__map">
                <AreaMapPanel
                  areas={areas}
                  selectedAreaId={selectedAreaId}
                  onSelectArea={setSelectedAreaId}
                />
              </div>

              <div className="map-layout__list">
                <ul className="map-area-list" aria-label="Danh sách khu vực nuôi trồng">
                  {areas.map((area) => {
                    const isSelected = selectedAreaId === area.id

                    return (
                      <li key={area.id}>
                        <article
                          className={`map-area-card${isSelected ? ' map-area-card--selected' : ''}`}
                        >
                          <div className="map-area-card__header">
                            <h2 className="map-area-card__title">
                              <MapPin size={18} aria-hidden="true" focusable="false" />
                              <span>{area.name}</span>
                            </h2>
                            <button
                              className={`map-area-card__select${isSelected ? ' map-area-card__select--active' : ''}`}
                              type="button"
                              aria-label={`Chọn khu vực ${area.name}`}
                              aria-pressed={isSelected}
                              onClick={() =>
                                setSelectedAreaId((prev) => (prev === area.id ? null : area.id))
                              }
                            >
                              {isSelected ? 'Đang chọn' : 'Chọn khu vực'}
                            </button>
                          </div>

                          <dl className="map-area-card__stats">
                            <div>
                              <dt>Nguồn cung</dt>
                              <dd>{area.open_listings_count} nguồn cung đang mở</dd>
                            </div>
                            <div>
                              <dt>Sản lượng còn lại</dt>
                              <dd>{formatQuantityKg(area.total_available_quantity_kg)}</dd>
                            </div>
                            <div>
                              <dt>Hộ xác minh</dt>
                              <dd>{area.verified_farms_count} hộ đã xác minh</dd>
                            </div>
                          </dl>

                          <Link
                            className="map-area-card__link"
                            to={`/nguon-cung?area_id=${area.id}`}
                            aria-label={`Xem nguồn cung tại ${area.name}`}
                          >
                            <span>Xem nguồn cung tại khu vực này</span>
                            <ArrowRight size={16} aria-hidden="true" focusable="false" />
                          </Link>
                        </article>
                      </li>
                    )
                  })}
                </ul>
              </div>
            </div>
          </>
        ) : null}
      </div>
    </div>
  )
}

export default FarmingAreaMapPage

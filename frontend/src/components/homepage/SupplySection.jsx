import { useEffect, useState } from 'react'
import { ArrowRight, Search } from 'lucide-react'
import { Link, useNavigate } from 'react-router-dom'
import { ErrorState } from '../feedback'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'
import '../../features/farm/farm.css'
import '../../features/discovery/styles/discovery.css'
import {
  DISCOVERY_DEFAULTS,
  PublicSupplyCard,
  buildSearchParamsFromFilters,
  fetchPublicSpeciesOptions,
  fetchPublicSupplyListings,
} from '../../features/discovery'

const PREVIEW_SKELETON_KEYS = ['home-s1', 'home-s2', 'home-s3']

function SupplySection() {
  const { supply } = homepageContent
  const navigate = useNavigate()
  const [searchText, setSearchText] = useState('')
  const [selectedSpeciesId, setSelectedSpeciesId] = useState('')
  const [speciesOptions, setSpeciesOptions] = useState([])
  const [listings, setListings] = useState([])
  const [status, setStatus] = useState('loading')
  const [errorMessage, setErrorMessage] = useState('')
  const [reloadTick, setReloadTick] = useState(0)

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    fetchPublicSpeciesOptions({ signal: controller.signal })
      .then((items) => {
        if (active) {
          setSpeciesOptions(items)
        }
      })
      .catch(() => {
        // Không chặn tải nguồn cung nếu danh mục lỗi tạm thời.
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [])

  useEffect(() => {
    const controller = new AbortController()
    let active = true

    setStatus('loading')
    setErrorMessage('')

    fetchPublicSupplyListings(
      {
        per_page: DISCOVERY_DEFAULTS.HOME_PREVIEW_PER_PAGE,
        page: 1,
        sort: DISCOVERY_DEFAULTS.SORT,
      },
      { signal: controller.signal },
    )
      .then((result) => {
        if (!active) {
          return
        }
        setListings(result.items)
        setStatus(result.items.length > 0 ? 'data' : 'empty')
      })
      .catch((error) => {
        if (!active || error?.name === 'AbortError') {
          return
        }
        setErrorMessage(error?.message || 'Không thể tải danh sách nguồn cung. Vui lòng thử lại.')
        setStatus('error')
      })

    return () => {
      active = false
      controller.abort()
    }
  }, [reloadTick])

  const handleSearchSubmit = (event) => {
    event.preventDefault()
    const params = buildSearchParamsFromFilters({
      q: searchText.trim(),
      species_id: selectedSpeciesId,
    })
    const query = params.toString()
    navigate(query ? `/nguon-cung?${query}` : '/nguon-cung')
  }

  return (
    <section className="supply-section" id={supply.id} aria-labelledby="supply-heading">
      <div className="page-container">
        <Reveal className="section-intro supply-section__intro">
          <div>
            <h2 className="section-title" id="supply-heading">
              {supply.headingStart}{' '}
              <em>{supply.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{supply.introduction}</p>
        </Reveal>

        <form className="supply-filters supply-filters--home" onSubmit={handleSearchSubmit}>
          <label className="sr-only" htmlFor="supply-search">{supply.searchLabel}</label>
          <span className="supply-filters__search-icon">
            <Search aria-hidden="true" focusable="false" />
          </span>
          <input
            id="supply-search"
            type="search"
            value={searchText}
            maxLength={100}
            placeholder={supply.searchPlaceholder}
            onChange={(event) => setSearchText(event.target.value)}
          />
          <label className="sr-only" htmlFor="supply-species">{supply.filterLabel}</label>
          <select
            id="supply-species"
            value={selectedSpeciesId}
            onChange={(event) => setSelectedSpeciesId(event.target.value)}
          >
            <option value="">{supply.allTypes}</option>
            {speciesOptions.map((species) => (
              <option value={String(species.id)} key={species.id}>
                {species.name}
              </option>
            ))}
          </select>
          <button className="discovery-search-submit" type="submit">
            <span>Tìm nguồn cung</span>
          </button>
        </form>

        {status === 'loading' ? (
          <div
            className="supply-grid"
            role="status"
            aria-label="Đang tải nguồn cung mới nhất"
            aria-live="polite"
          >
            {PREVIEW_SKELETON_KEYS.map((key) => (
              <div className="discovery-skeleton" key={key} aria-hidden="true">
                <div className="discovery-skeleton__media" />
                <div className="discovery-skeleton__body">
                  <div className="discovery-skeleton__line" />
                  <div className="discovery-skeleton__line discovery-skeleton__line--short" />
                  <div className="discovery-skeleton__line" />
                </div>
              </div>
            ))}
          </div>
        ) : null}

        {status === 'error' ? (
          <div className="supply-section__feedback">
            <ErrorState
              title="Không thể tải nguồn cung"
              message={errorMessage}
              onRetry={() => setReloadTick((tick) => tick + 1)}
              retryLabel="Thử lại"
            />
          </div>
        ) : null}

        {status === 'empty' ? (
          <p className="supply-empty" role="status">
            {supply.emptyState}
          </p>
        ) : null}

        {status === 'data' ? (
          <Reveal as="ul" variant="stagger" className="supply-grid" aria-live="polite">
            {listings.map((listing, index) => (
              <li key={listing.id} style={{ '--stagger-index': index }}>
                <PublicSupplyCard listing={listing} />
              </li>
            ))}
          </Reveal>
        ) : null}

        <div className="supply-section__footer-bar">
          <p className="supply-footnote">{supply.footnote}</p>
          <Link className="button button--small button--outline" to="/nguon-cung">
            <span>Xem tất cả nguồn cung</span>
            <ArrowRight size={16} aria-hidden="true" focusable="false" />
          </Link>
        </div>
      </div>
    </section>
  )
}

export default SupplySection

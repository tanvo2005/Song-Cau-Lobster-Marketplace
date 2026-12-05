import { useState } from 'react'
import { ArrowUpRight, MapPin, Search } from 'lucide-react'
import { Link } from 'react-router-dom'
import lobsterFlower from '../../assets/homepage/tomhumbong.avif'
import lobsterGreen from '../../assets/homepage/tomhumxanh.avif'
import lobsterVariety from '../../assets/homepage/dadangchungloai.avif'
import { homepageContent } from '../../content/homepageContent'

const supplyImages = {
  lobsterFlower,
  lobsterGreen,
  lobsterVariety,
}

function SupplyCard({ card, content }) {
  return (
    <article className="supply-card" aria-labelledby={`${card.id}-title`}>
      <div className="supply-card__image-wrap">
        <img
          src={supplyImages[card.image]}
          alt={card.imageAlt}
          width={card.imageDimensions.width}
          height={card.imageDimensions.height}
          loading="lazy"
          decoding="async"
        />
        <span className="supply-card__badge">{content.listingBadge}</span>
      </div>
      <div className="supply-card__body">
        <h3 id={`${card.id}-title`}>{card.title}</h3>
        <p className="supply-card__location">
          <MapPin aria-hidden="true" focusable="false" />
          {card.location}
        </p>
        <dl className="supply-card__specifications">
          {content.specifications.map((specification) => (
            <div key={specification.key}>
              <dt>{specification.label}</dt>
              <dd>{card[specification.key]}</dd>
            </div>
          ))}
        </dl>
        <div className="supply-card__actions">
          <div>
            <span>{content.priceLabel}</span>
            <Link to="/dang-ky">{content.priceAction}</Link>
          </div>
          <Link
            className="supply-card__arrow"
            to="/dang-ky"
            aria-label={`${content.arrowActionLabel} ${card.title}`}
          >
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
        </div>
      </div>
    </article>
  )
}

function SupplySection() {
  const { supply } = homepageContent
  const [searchText, setSearchText] = useState('')
  const [selectedSpecies, setSelectedSpecies] = useState('')
  const normalizedSearch = searchText.trim().toLocaleLowerCase('vi')
  const speciesOptions = [...new Set(supply.cards.map((card) => card.species))]
  const matchingCards = supply.cards.filter((card) => {
    const matchesText = Object.values(card)
      .filter((value) => typeof value === 'string')
      .some((value) => value.toLocaleLowerCase('vi').includes(normalizedSearch))
    return matchesText && (!selectedSpecies || card.species === selectedSpecies)
  })

  return (
    <section className="supply-section" id={supply.id} aria-labelledby="supply-heading">
      <div className="page-container">
        <div className="section-intro supply-section__intro">
          <div>
            <p className="section-eyebrow">{supply.eyebrow}</p>
            <h2 className="section-title" id="supply-heading">
              {supply.headingStart}{' '}
              <em>{supply.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{supply.introduction}</p>
        </div>

        <div className="supply-filters">
          <label className="sr-only" htmlFor="supply-search">{supply.searchLabel}</label>
          <span className="supply-filters__search-icon">
            <Search aria-hidden="true" focusable="false" />
          </span>
          <input
            id="supply-search"
            type="search"
            value={searchText}
            placeholder={supply.searchPlaceholder}
            onChange={(event) => setSearchText(event.target.value)}
          />
          <label className="sr-only" htmlFor="supply-species">{supply.filterLabel}</label>
          <select
            id="supply-species"
            value={selectedSpecies}
            onChange={(event) => setSelectedSpecies(event.target.value)}
          >
            <option value="">{supply.allTypes}</option>
            {speciesOptions.map((species) => (
              <option value={species} key={species}>{species}</option>
            ))}
          </select>
        </div>

        {matchingCards.length ? (
          <ul className="supply-grid" aria-live="polite">
            {matchingCards.map((card) => (
              <li key={card.id}>
                <SupplyCard card={card} content={supply} />
              </li>
            ))}
          </ul>
        ) : (
          <p className="supply-empty" role="status">{supply.emptyState}</p>
        )}

        <p className="supply-footnote">{supply.footnote}</p>
      </div>
    </section>
  )
}

export default SupplySection

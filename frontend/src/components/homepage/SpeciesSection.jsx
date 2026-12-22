import { Info } from 'lucide-react'
import lobsterFlower from '../../assets/homepage/tomhumbong.avif'
import lobsterGreen from '../../assets/homepage/tomhumxanh.avif'
import lobsterVariety from '../../assets/homepage/dadangchungloai.avif'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'

const speciesImages = {
  lobsterFlower,
  lobsterGreen,
  lobsterVariety,
}

function SpeciesSection() {
  const { species } = homepageContent

  return (
    <section className="species-section" id={species.id} aria-labelledby="species-heading">
      <div className="page-container">
        <Reveal className="section-intro species-section__intro">
          <div>
            <h2 className="section-title" id="species-heading">
              {species.headingStart}{' '}
              <em>{species.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{species.introduction}</p>
        </Reveal>

        <Reveal as="ul" variant="stagger" className="species-grid">
          {species.cards.map((card, index) => (
            <li
              className="species-card"
              key={card.title}
              style={{ '--stagger-index': index }}
            >
              <img
                className="species-card__image"
                src={speciesImages[card.image]}
                alt={card.imageAlt}
                width={card.imageDimensions.width}
                height={card.imageDimensions.height}
                loading="lazy"
                decoding="async"
              />
              <div className="species-card__copy">
                <p className="species-card__eyebrow">{card.eyebrow}</p>
                <h3>{card.title}</h3>
                <p>{card.description}</p>
              </div>
            </li>
          ))}
        </Reveal>

        <Reveal as="aside" className="species-notice">
          <Info aria-hidden="true" focusable="false" />
          <p>
            <strong>{species.noticeLead}</strong> {species.notice}
          </p>
        </Reveal>
      </div>
    </section>
  )
}

export default SpeciesSection

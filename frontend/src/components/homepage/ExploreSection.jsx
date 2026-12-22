import { ArrowRight } from 'lucide-react'
import coastalView from '../../assets/homepage/khamphasongcau.avif'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'

function ExploreSection() {
  const { explore } = homepageContent

  return (
    <section className="explore-section" id={explore.id} aria-labelledby="explore-heading">
      <div className="page-container explore-section__layout">
        <Reveal className="explore-section__copy">
          <h2 className="section-title" id="explore-heading">{explore.heading}</h2>
          <p className="explore-section__description">{explore.description}</p>
          <ul className="explore-highlights">
            {explore.highlights.map((highlight) => (
              <li key={highlight.title}>
                <h3>{highlight.title}</h3>
                <p>{highlight.description}</p>
              </li>
            ))}
          </ul>
          <a className="explore-section__action" href={explore.actionHref}>
            {explore.action}
            <ArrowRight aria-hidden="true" focusable="false" />
          </a>
        </Reveal>
        <Reveal
          as="img"
          className="explore-section__image"
          staggerIndex={1}
          src={coastalView}
          alt={explore.imageAlt}
          width="6240"
          height="4160"
          loading="lazy"
          decoding="async"
        />
      </div>
    </section>
  )
}

export default ExploreSection

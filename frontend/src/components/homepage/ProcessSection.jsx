import { ArrowUpRight } from 'lucide-react'
import { Link } from 'react-router-dom'
import { homepageContent } from '../../content/homepageContent'
import { Reveal } from '../../lib/motion'

function ProcessSection() {
  const { process } = homepageContent

  return (
    <section className="process-section" id={process.id} aria-labelledby="process-heading">
      <div className="page-container">
        <Reveal className="process-section__intro">
          <h2 className="section-title" id="process-heading">{process.heading}</h2>
          <p>{process.introduction}</p>
        </Reveal>

        <Reveal as="ol" variant="stagger" className="process-steps">
          {process.steps.map((step, index) => (
            <li
              className="process-step"
              key={step.number}
              style={{ '--stagger-index': index }}
            >
              <span className="process-step__number" aria-hidden="true">{step.number}</span>
              <h3>{step.title}</h3>
              <p>{step.description}</p>
            </li>
          ))}
        </Reveal>

        <div className="process-section__actions">
          <Link className="button" to="/dang-ky">
            {process.supplyAction}
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
          <Link className="button button--outline" to="/dang-ky">
            {process.quoteAction}
            <ArrowUpRight aria-hidden="true" focusable="false" />
          </Link>
        </div>
      </div>
    </section>
  )
}

export default ProcessSection

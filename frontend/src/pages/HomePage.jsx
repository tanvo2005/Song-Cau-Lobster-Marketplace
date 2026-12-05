import { Link } from 'react-router-dom'
import HeroSection from '../components/homepage/HeroSection'
import { homepageContent } from '../content/homepageContent'

function HomePage() {
  const { legacy } = homepageContent

  return (
    <>
      <HeroSection />
      <div className="home-page">
        <section className="home-board" aria-labelledby="participants-title">
        <div className="home-board__roles">
          <h2 id="participants-title">{legacy.participantsHeading}</h2>
          <Link className="text-link home-board__register-link" to="/dang-ky">
            {legacy.registerLink}
          </Link>
          <ul className="participant-list">
            {legacy.participants.map((participant, index) => (
              <li className={`participant-row participant-row--${index + 1}`} key={participant.name}>
                <h3>{participant.name}</h3>
                <p>{participant.description}</p>
              </li>
            ))}
          </ul>
        </div>
        </section>

        <section className="trade-section" id="cach-hoat-dong" aria-labelledby="trade-title">
          <div className="section-heading">
            <h2 id="trade-title">{legacy.tradeHeading}</h2>
            <p>{legacy.tradeIntroduction}</p>
          </div>
          <ol className="trade-steps">
            {legacy.tradeSteps.map((step) => (
              <li className="trade-step" key={step.title}>
                <h3>{step.title}</h3>
                <p>{step.description}</p>
              </li>
            ))}
          </ol>
        </section>

        <section className="settlement-section" aria-labelledby="settlement-title">
          <div className="settlement-section__copy">
            <h2 id="settlement-title">{legacy.settlementHeading}</h2>
            <p>{legacy.settlementDescription}</p>
          </div>
          <p className="settlement-section__stamp">
            {legacy.settlementStamp[0]}<br />{legacy.settlementStamp[1]}
          </p>
        </section>

        <section className="closing-section" aria-labelledby="closing-title">
          <h2 id="closing-title">{legacy.closingHeading}</h2>
          <p>{legacy.closingDescription}</p>
          <Link className="button button--light" to="/dang-ky">{legacy.closingAction}</Link>
        </section>
      </div>
    </>
  )
}

export default HomePage

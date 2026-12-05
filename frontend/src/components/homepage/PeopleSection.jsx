import coastalBlue from '../../assets/homepage/sacxanhvungbien.avif'
import seaCages from '../../assets/homepage/longbegiuabien.avif'
import coastalWorkers from '../../assets/homepage/nhipsongnguoilambien.avif'
import { homepageContent } from '../../content/homepageContent'

const peopleImages = {
  coastalBlue,
  seaCages,
  coastalWorkers,
}

function PeopleSection() {
  const { people } = homepageContent

  return (
    <section className="people-section" id={people.id} aria-labelledby="people-heading">
      <div className="page-container">
        <div className="section-intro people-section__intro">
          <div>
            <p className="section-eyebrow">{people.eyebrow}</p>
            <h2 className="section-title" id="people-heading">
              {people.headingStart}{' '}
              <em>{people.headingHighlight}</em>
            </h2>
          </div>
          <p className="section-intro__description">{people.introduction}</p>
        </div>

        <ul className="people-grid">
          {people.photos.map((photo) => (
            <li className="people-card" key={photo.caption}>
              <img
                src={peopleImages[photo.image]}
                alt={photo.imageAlt}
                width={photo.imageDimensions.width}
                height={photo.imageDimensions.height}
                loading="lazy"
                decoding="async"
              />
              <p>{photo.caption}</p>
            </li>
          ))}
        </ul>
      </div>
    </section>
  )
}

export default PeopleSection

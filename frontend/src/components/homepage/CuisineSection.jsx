import lobsterCheese from '../../assets/homepage/tomhumnuong.avif'
import steamedLobster from '../../assets/homepage/tomhumhap.avif'
import lobsterPorridge from '../../assets/homepage/chaotomhum.avif'
import grilledLobster from '../../assets/homepage/tomhumnuongmoi.avif'
import { homepageContent } from '../../content/homepageContent'

const dishImages = {
  lobsterCheese,
  steamedLobster,
  lobsterPorridge,
  grilledLobster,
}

function CuisineSection() {
  const { cuisine } = homepageContent

  return (
    <section className="cuisine-section" id={cuisine.id} aria-labelledby="cuisine-heading">
      <div className="page-container">
        <div className="cuisine-section__intro">
          <p className="section-eyebrow">{cuisine.eyebrow}</p>
          <h2 className="section-title" id="cuisine-heading">{cuisine.heading}</h2>
          <p className="cuisine-section__description">{cuisine.introduction}</p>
        </div>

        <ul className="cuisine-grid">
          {cuisine.dishes.map((dish) => (
            <li className="cuisine-card" key={dish.title}>
              <img
                src={dishImages[dish.image]}
                alt={dish.imageAlt}
                width={dish.imageDimensions.width}
                height={dish.imageDimensions.height}
                loading="lazy"
                decoding="async"
              />
              <h3>{dish.title}</h3>
            </li>
          ))}
        </ul>

        <p className="cuisine-section__note">{cuisine.note}</p>
      </div>
    </section>
  )
}

export default CuisineSection

# Design system

## Direction

**Thương hiệu miền biển Sông Cầu** — public homepage uses the brand register: welcoming coastal photography, clear white surfaces with mint accents, deep navy typography, coral calls to action, and expressive serif accents. Application screens added later use the product register, prioritizing dense task flows and operational clarity.

The homepage is informational. Do not imply live listings, prices, quantities, testimonials, or performance claims when the source content does not provide them.

## Design tokens

All new homepage colors, type sizes, spacing, radii, and shadows must use the tokens in `src/index.css` (Tailwind theme tokens and their CSS custom properties). Do not introduce one-off visual values in section components.

### Color

| Token | Value | Use |
| --- | --- | --- |
| `brand-navy` | `#0E3247` | Headings, primary surfaces, and text on coral controls |
| `footer` | `#072B36` | Footer surface |
| `brand-coral` | `#F07452` | Primary action surfaces and decorative accents |
| `brand-peach` | `#F4A28C` | Highlight text on dark surfaces |
| `mint` | `#EFF6F6` | Supply section |
| `mint-badge` | `#E2F1EF` | Icon and notice backgrounds |
| `body` | `#52606D` | Body copy |
| `muted` | `#666F7B` | Secondary copy; selected for AA contrast on light surfaces |
| `text-coral` | `#B0543A` | Coral-colored text on light surfaces; selected for AA contrast |
| `coral-label` | `#0E3247` | Text on coral controls; selected for AA contrast |
| `white` | `#FFFFFF` | Page, cards, and light section surfaces |
| `header-paper` | `#FBF8F3` | Sticky header and mobile menu; matched to the paper tone in the wordmark |
| `step-number` | `#A3D5D3` | Decorative process-step numbers |
| `footer-muted` | `#B7C8CB` | Secondary footer copy |
| `footer-line` | `rgb(255 255 255 / 18%)` | Footer divider |
| `status-neutral-bg` / `status-neutral-text` | `#EEF2F5` / `#334155` | Neutral status badges (e.g. unsubmitted verification, inactive raft; >= 4.5:1 AA) |
| `status-warning-bg` / `status-warning-text` | `#FEF3C7` / `#78350F` | Warning/pending status badges and ADR-0004 moderation notices (>= 4.5:1 AA) |
| `status-success-bg` / `status-success-text` | `#DCFCE7` / `#14532D` | Verified farm, active raft, and success feedback banners (>= 4.5:1 AA) |
| `status-danger-bg` / `status-danger-text` | `#FEECE8` / `#9A3412` | Rejected verification and destructive/error status badges (>= 4.5:1 AA) |
| `input-border` | `#7F8B96` | Interactive control borders on white/mint surfaces (>= 3:1 WCAG 1.4.11 non-text contrast) |
| `scrim` | `rgb(14 50 71 / 48%)` | Modal and mobile drawer backdrop overlay |
| `focus-ring-color` / `focus-ring-halo` | `var(--color-brand-navy)` (`#0E3247`) / `rgb(14 50 71 / 16%)` | Refined global focus border + inner crisp ring + soft halo for `input`, `textarea`, `select` (>= 3:1 WCAG 1.4.11 on white/mint/mint-badge and vs unfocused border) |
| `focus-ring-error-color` / `focus-ring-error-halo` | `var(--color-status-danger-text)` (`#9A3412`) / `rgb(154 52 18 / 18%)` | Distinct error focus border + halo for `[aria-invalid="true"]` inputs (>= 3:1 WCAG 1.4.11 on white/mint/mint-badge) |
| `focus-ring-inner-width` / `focus-ring-width` / `focus-ring-offset` | `1px` / `4px` / `0px` | Zero-layout-shift focus shadow geometry (keeps `outline: 2px solid transparent` for Windows `forced-colors`) |

Use the full-strength coral as a background or decorative accent, not as normal-sized text on a light background. Pair coral controls with navy text, not white text. Recheck text over photography against the rendered image and overlay.

### Typography

- Sans: **Be Vietnam Pro**, weights 400, 600, and 700.
- Expressive italic serif: **Playfair Display**, Vietnamese subset, weight 400 italic.
- Body copy and primary controls use the 16px `text-body` role; compact supporting copy and footer navigation use 14px `text-small`. Reserve 12px `text-eyebrow` for short labels and dense metadata. Keep long prose within 65–75ch where layout allows.
- Section headings stand without eyebrow labels in Sections 2–8, and Section 2 participant icons sit beside their titles without tile backgrounds (approved M2 revision).
- Preserve the Hero's badge/origin row and the closing CTA label; these were not part of the approved M2 change.
- Use the `font-*` and `text-*` theme tokens rather than literal font names or sizes in section styles.
- Card headings and process-step numbers use `text-card-heading` and `text-step-number` tokens. Application workspace titles use `text-workspace-heading`.

### Spacing, shape, and elevation

- Spacing uses a 4px-based scale (`--spacing` and `--space-*`).
- Buttons use the `lg` radius; cards use `2xl`; larger feature/CTA surfaces use `3xl`; pill actions use the full radius.
- Cards use the restrained `card` shadow. Use the `raised` shadow only for elements that need clear elevation.
- Shared content width is 76rem. Controls have a minimum 44px target.
- The authenticated header may expand up to `container-header-wide` (90rem) to accommodate role actions without overlapping the logo or navigation; it hides the duplicate “Khám phá nguồn cung” CTA and collapses to the hamburger menu at `<= 85rem` (1360px), while the guest header retains its `70rem` (1120px) breakpoint unchanged.
- The shared brand mark, footer mark, and photo-card height use `width-brand`, `width-footer-logo`, and `height-photo-card` tokens.
- Application forms (auth screens) use `width-auth-card`, `width-user-name`, `size-choice-indicator`, `opacity-disabled`, `duration-fast`, and `ease-standard`. After a failed submit, move focus to the first invalid control; selectable cards show a visible `:focus-within` ring.
- Text/select form inputs (`input`, `textarea`, `select`, excluding radio/checkbox/file/button types) share a single global focus rule in `src/index.css` using `outline: 2px solid transparent` (preserving Windows High Contrast / `forced-colors`), brand-navy border + dual `box-shadow` focus ring (switching to danger tokens when `aria-invalid="true"`), zero layout shift, and `prefers-reduced-motion` support. Links, buttons, `summary`, and clickable cards retain their existing `3px solid` `:focus-visible`/`:focus-within` outline.

### Motion

| Token | Value | Use |
| --- | --- | --- |
| `motion-duration-hover` | `200ms` | CTA button hover and arrow nudge transitions |
| `motion-duration-zoom` | `350ms` | Subtle photo hover zoom inside rounded frames |
| `motion-duration-reveal` | `550ms` | Scroll reveal and heading fade-slide-up transitions |
| `motion-duration-hero-image` | `650ms` | Hero background clip-path + gentle scale reveal |
| `motion-count-duration` | `1200ms` | Number counter ease-out duration on public stats |
| `motion-ease-out` | `cubic-bezier(0.22, 1, 0.36, 1)` | Decelerated coastal motion easing |
| `motion-distance-y` | `1.25rem` | Vertical slide distance (`20px`) for fade-up reveals |
| `motion-stagger-step` | `90ms` | Delay increment between staggered sibling cards |
| `motion-zoom-scale` | `1.05` | Maximum hover scale for card photography |

- Motion only enhances GPU-composited properties (`transform`, `opacity`, `clip-path`). Never animate layout geometry (`width`, `height`, `top`, `left`, `margin`, `padding`).
- Never apply `opacity: 0` to the Hero LCP image (`IMG.hero-section__image`); hero image reveal keeps the majority of the image painted at `0ms` so LCP is not delayed.
- Scroll reveals are progressively enhanced: initial hidden state applies only after JS confirms `IntersectionObserver` is available, `prefers-reduced-motion` is not `reduce`, and the element is below the current viewport; each element animates once and unobserves.
- Hover zoom and CTA lift transforms are scoped to `@media (hover: hover) and (pointer: fine)` and disabled under `@media (prefers-reduced-motion: reduce)`. Never apply magnetic cursor tracking or wrap Leaflet map containers in reveal transforms.

## Layout and interaction

- Keep the navigation sticky and give in-page targets scroll margin so headings are not obscured.
- Use the shared page container and spacing tokens at desktop and mobile breakpoints.
- At 360px, 768px, and 1280px, preserve hierarchy and avoid horizontal overflow.
- The mobile menu must be keyboard operable, expose its expanded state, and show focus.
- Respect `prefers-reduced-motion`.
- Use semantic landmarks, one clear `h1`, Vietnamese alternative text for informative images, and visible keyboard focus.
- Meet WCAG AA for normal text. Decorative step numbers may be hidden from assistive technology; text must still carry the meaning.
- The pale step-number token is intentionally decorative and `aria-hidden`; footer-muted retains 8.62:1 contrast on the approved footer surface.

## Homepage content and assets

- The public homepage follows the brand register; future application screens follow the product register.
- Implement sections 1–8 and 10 only. Section 9 (interactive map) is out of scope. “Bản đồ” navigation labels remain plain text until a destination exists.
- Treat `docs/design/HOMEPAGE_CONTENT.md` as the source of truth for copy; the approved M2 palette uses the existing white token. Use the corresponding section images for composition. Ignore generated `[cite: ...]` strings.
- Use only supplied homepage imagery. Do not fetch or hotlink replacement photography. Preserve source images when creating any optimized derivative.
- Do not display fabricated supply data or present the three sample supply cards as live listings.
- `/dang-nhap` and `/dang-ky` remain navigation placeholders until Lát 6B.

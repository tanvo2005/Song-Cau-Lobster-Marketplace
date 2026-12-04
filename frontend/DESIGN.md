# Design system

## Direction

**Bảng chợ sớm** — trang chủ như bảng thông tin cộng đồng ven biển: một mặt bảng xanh mực làm nền cho chữ sáng, các dòng vai trò được phân cấp rõ và hành động nổi bật. Không mô phỏng bảng giá hoặc nguồn hàng đang hoạt động.

## Tokens

```css
:root {
  --color-paper: #faf7f2;
  --color-board: #173a56;
  --color-ink: #173a56;
  --color-sea: #33a99b;
  --color-sea-ink: #102f2d;
  --color-coral: #e76b55;
  --color-sun: #efc46d;
  --color-muted: #526977;
  --color-line: #d7d0c7;

  --font-body: "Be Vietnam Pro", sans-serif;

  --space-1: 0.25rem;
  --space-2: 0.5rem;
  --space-3: 0.75rem;
  --space-4: 1rem;
  --space-6: 1.5rem;
  --space-8: 2rem;
  --space-12: 3rem;
  --space-16: 4rem;

  --content-width: 76rem;
  --tap-target-min: 2.75rem;
}
```

## Typography

Self-host Be Vietnam Pro with Vietnamese glyph coverage. Use weights 400, 500, 600, and 700 for readable body text and a sturdy display scale. Keep body copy comfortably readable and limit long lines to approximately 70 characters.

## Surfaces and components

- Use warm paper as the page ground; the first noticeboard is a large ink-navy surface.
- Teal, coral, and sun yellow identify meaningful areas and actions, not decorative gradients.
- Build the noticeboard from full-width bands, ruled lists, and irregularly weighted information rows; do not make repeated equal cards the page skeleton.
- Keep the logo crop clean and unaltered. Use authored line work only where it explains the connection between participants.

## Interaction and accessibility

- Vietnamese copy, semantic landmarks, one clear `h1`, visible keyboard focus, and target sizes of at least 44px.
- Meet WCAG AA contrast for normal text. Coral and yellow are accents unless a measured foreground/background pair passes.
- Motion is limited to one purposeful transition; honor `prefers-reduced-motion`.
- At 360px, 768px, and 1280px, preserve hierarchy and avoid horizontal overflow.

## Asset and content boundaries

- Use only the supplied logo artwork; do not fetch or hotlink product photography.
- Never display fabricated listings, prices, quantities, testimonials, or performance claims.
- `/dang-nhap` and `/dang-ky` are navigation placeholders only until Lát 6B.

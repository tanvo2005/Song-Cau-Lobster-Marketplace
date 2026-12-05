export const homepageContent = {
  header: {
    brandLabel: 'SC-Lobster, về trang chủ',
    logoAlt: 'SC-Lobster',
    navigationLabel: 'Điều hướng chính',
    openMenuLabel: 'Mở menu',
    closeMenuLabel: 'Đóng menu',
    links: [
      { label: 'Về chúng tôi', href: '#cau-chuyen' },
      { label: 'Tôm hùm Sông Cầu', href: '#tom-hum-song-cau' },
      { label: 'Nguồn cung', href: '#nguon-cung' },
      { label: 'Khám phá', href: '#kham-pha' },
      { label: 'Bản đồ' },
      { label: 'Cách hoạt động', href: '#cach-hoat-dong' },
    ],
    discoverLabel: 'Khám phá nguồn cung ↗',
    loginLabel: 'Đăng nhập',
    registerLabel: 'Đăng ký',
  },
  hero: {
    badge: 'THỦ PHỦ TÔM HÙM · SÔNG CẦU',
    origin: 'TỪ VÙNG BIỂN SÔNG CẦU',
    accessiblePrefix: 'Tôm hùm Sông Cầu — ',
    headlineStart: 'Kết nối từ biển,',
    headlineHighlight: 'vươn xa giá trị.',
    description:
      'SC-Lobster là điểm hẹn của người nuôi, thương lái và khách hàng — cùng khám phá nguồn tôm hùm Sông Cầu và câu chuyện của miền biển trù phú.',
    primaryAction: 'Tìm nguồn cung →',
    secondaryAction: 'Khám phá SC-Lobster',
    location: 'Sông Cầu, Phú Yên · Nơi biển nuôi dưỡng sinh kế',
    imageAlt: 'Toàn cảnh vịnh Sông Cầu, núi ven biển và lồng bè nuôi tôm hùm.',
  },
  story: {
    id: 'cau-chuyen',
    eyebrow: 'CÂU CHUYỆN SC-LOBSTER',
    headingStart: 'Một nhịp cầu từ',
    headingHighlight: 'biển xanh',
    headingEnd: 'đến thị trường.',
    description:
      'SC-Lobster là không gian khám phá và kết nối giao thương tôm hùm Sông Cầu. Chúng tôi mong muốn giúp người nuôi giới thiệu nguồn cung, giúp đối tác tìm hiểu sản phẩm và cùng lan tỏa giá trị của vùng biển quê hương.',
    action: 'Cách chúng tôi kết nối',
    actionHref: '#cach-hoat-dong',
    participants: [
      {
        icon: 'anchor',
        title: 'Người nuôi',
        description: 'Chia sẻ câu chuyện và nguồn cung từ lồng bè.',
      },
      {
        icon: 'handshake',
        title: 'Thương lái',
        description: 'Tìm hiểu chủng loại, quy cách và cơ hội hợp tác.',
      },
      {
        icon: 'heart',
        title: 'Khách hàng',
        description: 'Khám phá đặc sản, văn hóa và vẻ đẹp địa phương.',
      },
    ],
  },
  species: {
    id: 'tom-hum-song-cau',
    eyebrow: 'BÁU VẬT DƯỚI LÀN NƯỚC',
    headingStart: 'Gặp gỡ',
    headingHighlight: 'tôm hùm Sông Cầu.',
    introduction:
      'Vùng nước ven bờ và nghề nuôi lồng bè tạo nên những sản vật biển có giá trị, gắn với sinh kế của cộng đồng địa phương.',
    cards: [
      {
        eyebrow: '01 / SẮC MÀU NỔI BẬT',
        title: 'Tôm hùm bông',
        description:
          'Vỏ mang họa tiết đốm đặc trưng, thân chắc, kích thước lớn; được ưa chuộng trong các món ăn cao cấp.',
        image: 'lobsterFlower',
        imageDimensions: { width: 4928, height: 3264 },
        imageAlt: 'Tôm hùm bông với các đốm đặc trưng dưới nước.',
      },
      {
        eyebrow: '02 / HƯƠNG VỊ BIỂN',
        title: 'Tôm hùm xanh',
        description:
          'Dáng thon hơn, sắc vỏ xanh nâu; phù hợp nhiều cách chế biến từ hấp đến nướng.',
        image: 'lobsterGreen',
        imageDimensions: { width: 4000, height: 3000 },
        imageAlt: 'Tôm hùm xanh dưới nước.',
      },
      {
        eyebrow: '03 / GIÁ TRỊ ĐỊA PHƯƠNG',
        title: 'Đa dạng chủng loại',
        description:
          'Mỗi loài có màu sắc, cỡ thương phẩm và thời gian sinh trưởng khác nhau, góp phần tạo nên nguồn hàng phong phú.',
        image: 'lobsterVariety',
        imageDimensions: { width: 3024, height: 4032 },
        imageAlt: 'Nhiều con tôm hùm tươi sống trong khay.',
      },
    ],
    noticeLead: 'Từ biển đến sinh kế:',
    notice:
      'nghề nuôi tôm hùm lồng bè tạo giá trị kinh tế cho người dân Sông Cầu và góp phần làm nên danh tiếng “thủ phủ tôm hùm”.',
  },
  supply: {
    id: 'nguon-cung',
    eyebrow: 'KẾT NỐI GIAO THƯƠNG',
    headingStart: 'Khám phá',
    headingHighlight: 'nguồn cung.',
    introduction:
      'Tìm theo chủng loại hoặc quy cách để hình dung nguồn hàng phù hợp. Các tin bên dưới là ví dụ minh họa.',
    searchLabel: 'Tìm nguồn cung theo loại tôm, kích thước hoặc khu vực',
    searchPlaceholder: 'Tìm loại tôm, kích thước, khu vực...',
    filterLabel: 'Lọc theo chủng loại',
    allTypes: 'Tất cả chủng loại',
    listingBadge: 'Nguồn cung minh họa',
    cards: [
      {
        id: 'supply-flower',
        image: 'lobsterFlower',
        imageDimensions: { width: 4928, height: 3264 },
        imageAlt: 'Tôm hùm bông dưới nước, ảnh minh họa nguồn cung.',
        title: 'Tôm hùm bông',
        location: 'Khu vực Vịnh Xuân Đài',
        size: 'Cỡ lớn',
        weight: '0.8–1.2 kg/con',
        quantity: '30–50 kg',
        species: 'Tôm hùm bông',
      },
      {
        id: 'supply-green',
        image: 'lobsterGreen',
        imageDimensions: { width: 4000, height: 3000 },
        imageAlt: 'Tôm hùm xanh dưới nước, ảnh minh họa nguồn cung.',
        title: 'Tôm hùm xanh',
        location: 'Khu vực Sông Cầu',
        size: 'Cỡ vừa',
        weight: '0.3–0.5 kg/con',
        quantity: '50–100 kg',
        species: 'Tôm hùm xanh',
      },
      {
        id: 'supply-variety',
        image: 'lobsterVariety',
        imageDimensions: { width: 3024, height: 4032 },
        imageAlt: 'Nhiều con tôm hùm trong khay, ảnh minh họa nguồn cung.',
        title: 'Tôm hùm bông',
        location: 'Khu vực đầm Cù Mông',
        size: 'Cỡ tuyển chọn',
        weight: '1–1.5 kg/con',
        quantity: '20–40 kg',
        species: 'Tôm hùm bông',
      },
    ],
    specifications: [
      { label: 'Kích thước', key: 'size' },
      { label: 'Trọng lượng', key: 'weight' },
      { label: 'Số lượng', key: 'quantity' },
      { label: 'Chủng loại', key: 'species' },
    ],
    priceLabel: 'Giá tham khảo',
    priceAction: 'Liên hệ báo giá',
    arrowActionLabel: 'Gửi yêu cầu báo giá cho',
    emptyState: 'Không có nguồn cung phù hợp',
    footnote:
      '*Nguồn cung, số lượng và giá hiển thị chỉ nhằm minh họa giao diện, không phải chào bán đang hoạt động. Vui lòng liên hệ để trao đổi thông tin thực tế.',
  },
  explore: {
    id: 'kham-pha',
    eyebrow: 'KHÁM PHÁ SÔNG CẦU',
    heading: 'Đến vì biển đẹp. Ở lại vì con người.',
    description:
      'Từ mặt nước yên bình đến những lồng bè nối nhau trên vịnh, Sông Cầu mang vẻ đẹp của thiên nhiên hòa cùng nhịp sống lao động miền biển.',
    highlights: [
      {
        title: 'Vịnh Xuân Đài',
        description: 'Không gian biển xanh, làng chài và những góc nhìn nên thơ.',
      },
      {
        title: 'Đầm Cù Mông',
        description: 'Vùng nước lặng gắn với sinh kế và đời sống của cư dân ven đầm.',
      },
      {
        title: 'Làng bè & ngư dân',
        description: 'Những ngày chăm bè, thu hoạch và gìn giữ nghề biển qua nhiều thế hệ.',
      },
    ],
    action: 'Tiếp tục hành trình ẩm thực',
    actionHref: '#am-thuc',
    image: 'coastalView',
    imageDimensions: { width: 6240, height: 4160 },
    imageAlt: 'Toàn cảnh vịnh Sông Cầu với thuyền trên biển xanh và núi ven bờ.',
  },
  people: {
    id: 'con-nguoi-mien-bien',
    eyebrow: 'CON NGƯỜI & MIỀN BIỂN',
    headingStart: 'Chạm vào nhịp sống',
    headingHighlight: 'Sông Cầu.',
    introduction:
      'Không chỉ là đặc sản, tôm hùm còn là câu chuyện về biển, lồng bè và những con người bền bỉ với nghề.',
    photos: [
      {
        image: 'coastalBlue',
        imageDimensions: { width: 6000, height: 4000 },
        caption: 'Sắc xanh vịnh biển Phú Yên',
        imageAlt: 'Vịnh biển Phú Yên xanh trong với thuyền thúng trên mặt nước.',
      },
      {
        image: 'seaCages',
        imageDimensions: { width: 4000, height: 3000 },
        caption: 'Những lồng bè giữa biển',
        imageAlt: 'Những lồng bè nuôi tôm hùm giữa vịnh Sông Cầu.',
      },
      {
        image: 'coastalWorkers',
        imageDimensions: { width: 3153, height: 4414 },
        caption: 'Nhịp sống người làm biển',
        imageAlt: 'Người làm biển chuyển khay tôm tại khu vực lồng bè.',
      },
    ],
  },
  cuisine: {
    id: 'am-thuc',
    eyebrow: 'HƯƠNG VỊ BIỂN KHƠI',
    heading: 'Mỗi món ngon, một lý do để nhớ.',
    introduction:
      'Tôm hùm Sông Cầu là nguồn cảm hứng cho những bữa ăn sum vầy và trải nghiệm ẩm thực đáng nhớ.',
    dishes: [
      {
        image: 'lobsterCheese',
        imageDimensions: { width: 4608, height: 3072 },
        title: 'Tôm hùm nướng phô mai',
        imageAlt: 'Món tôm hùm nướng phô mai trình bày trên đĩa.',
      },
      {
        image: 'steamedLobster',
        imageDimensions: { width: 2240, height: 3984 },
        title: 'Tôm hùm hấp',
        imageAlt: 'Tôm hùm hấp ăn kèm rau thơm.',
      },
      {
        image: 'lobsterPorridge',
        imageDimensions: { width: 5497, height: 7330 },
        title: 'Cháo tôm hùm',
        imageAlt: 'Tô cháo tôm hùm nóng với rau thơm.',
      },
      {
        image: 'grilledLobster',
        imageDimensions: { width: 6000, height: 4000 },
        title: 'Tôm hùm nướng mọi',
        imageAlt: 'Tôm hùm nướng mọi trên bếp than.',
      },
    ],
    note: 'Và còn nhiều đặc sản miền biển khác đang chờ bạn khám phá.',
  },
  process: {
    id: 'cach-hoat-dong',
    eyebrow: 'CÁCH HOẠT ĐỘNG',
    heading: 'Kết nối đơn giản, trao đổi rõ ràng.',
    introduction:
      'Một hành trình ngắn từ giới thiệu nguồn cung đến cuộc trao đổi trực tiếp giữa các bên.',
    steps: [
      {
        number: '01',
        title: 'Giới thiệu nguồn cung',
        description:
          'Hộ nuôi chuẩn bị thông tin về loại tôm, kích thước, trọng lượng, sản lượng dự kiến và thời điểm có hàng để gửi cho SC-Lobster.',
      },
      {
        number: '02',
        title: 'Tìm kiếm & lựa chọn',
        description:
          'Thương lái và khách hàng khám phá quy cách, đối chiếu nhu cầu và chọn nguồn cung muốn tìm hiểu thêm.',
      },
      {
        number: '03',
        title: 'Liên hệ & báo giá',
        description:
          'Gửi yêu cầu qua email để trao đổi giá, số lượng, thời gian và điều kiện giao nhận. Giao dịch được xác nhận trực tiếp giữa các bên.',
      },
    ],
    supplyAction: 'Gửi thông tin nguồn cung',
    quoteAction: 'Gửi yêu cầu báo giá',
  },
  closingCta: {
    eyebrow: 'CÙNG NHAU LAN TỎA GIÁ TRỊ',
    heading: 'Bạn là hộ nuôi tôm hùm?',
    description: 'Đưa nguồn cung của bạn đến gần hơn với thương lái và khách hàng.',
    action: 'Đăng ký trở thành hộ nuôi',
  },
  footer: {
    logoAlt: 'Biểu trưng SC-Lobster',
    brandHeading: 'Marketplace Tôm Hùm Sông Cầu',
    brandDescription:
      'Nền tảng kết nối hộ nuôi, thương lái và khách hàng; đồng hành cùng giá trị tôm hùm và văn hóa biển địa phương.',
    exploreHeading: 'Khám phá',
    exploreLinks: [
      { label: 'Nguồn cung tôm hùm', href: '#nguon-cung' },
      { label: 'Bản đồ vùng nuôi' },
      { label: 'Khám phá Sông Cầu', href: '#kham-pha' },
      { label: 'Ẩm thực địa phương', href: '#am-thuc' },
    ],
    supportHeading: 'Hỗ trợ',
    supportLinks: [
      'Hướng dẫn giao dịch',
      'Câu hỏi thường gặp',
      'Điều khoản sử dụng',
      'Chính sách bảo mật',
    ],
    contactHeading: 'Liên hệ',
    contactLines: [
      'Sông Cầu, Phú Yên, Việt Nam',
      'Thông tin hỗ trợ sẽ được công bố khi nền tảng ra mắt.',
      'Phiên bản thiết kế minh họa',
    ],
    copyright: '© 2026 SC-Lobster. Kết nối giá trị tôm hùm Sông Cầu.',
    note: 'Dữ liệu nguồn cung và hình món ăn mang tính minh họa.',
  },
}

import { DIAMOND_PRODUCTS, GOLD_PRODUCTS, SILVER_PRODUCTS, type Product } from './products'

import silverHamper from '../assets/images/silver-hamper.webp'
import silverHamper800 from '../assets/images/silver-hamper-800.webp'
import silverHamperAlt from '../assets/images/silver-hamper-alt.webp'
import silverHamperAlt800 from '../assets/images/silver-hamper-alt-800.webp'
import silverScene from '../assets/images/silver-hamper-grand-hall.webp'
import silverScene800 from '../assets/images/silver-hamper-grand-hall-800.webp'
import silverPackaging from '../assets/images/silver-packaging-trunk.webp'

import goldHamper from '../assets/images/gold-hamper.webp'
import goldHamper800 from '../assets/images/gold-hamper-800.webp'
import goldHamperAlt from '../assets/images/gold-hamper-alt.webp'
import goldHamperAlt800 from '../assets/images/gold-hamper-alt-800.webp'
import goldPackaging from '../assets/images/gold-packaging-two-trunks.webp'
import goldPackaging800 from '../assets/images/gold-packaging-two-trunks-800.webp'

import diamondHamper from '../assets/images/diamond-hamper.webp'
import diamondHamper800 from '../assets/images/diamond-hamper-800.webp'
import diamondHamperAlt from '../assets/images/diamond-hamper-alt.webp'
import diamondHamperAlt800 from '../assets/images/diamond-hamper-alt-800.webp'
import diamondPackaging from '../assets/images/diamond-packaging-three-trunks.webp'

export type CollectionSlug = 'silver' | 'gold' | 'diamond'

export interface Img {
  src: string
  /** Smaller variant for phones */
  srcSm?: string
  w: number
  h: number
  alt: string
  /** Cut-out on transparent background (no photo backdrop) */
  cutout?: boolean
  caption?: string
}

export interface Collection {
  slug: CollectionSlug
  name: string
  tier: string
  price: number
  tagline: string
  /** Short copy for cards */
  summary: string
  /** Full description as printed in the brochure */
  description: string
  trunks: number
  trunkLabel: string
  /** Packaging note as printed in the brochure */
  packagingNote: string
  identity: string
  /** Accent colour for this collection's identity */
  accent: string
  hamper: Img
  hamperAlt: Img
  packaging: Img
  scene?: Img
  products: Product[]
}

export const formatNaira = (n: number) => '₦' + n.toLocaleString('en-NG')

export const COLLECTIONS: Collection[] = [
  {
    slug: 'silver',
    name: 'Silver',
    tier: 'Tier 1',
    price: 1_250_000,
    tagline: 'A World of Thoughtful Indulgence.',
    summary:
      'A world of thoughtful indulgence. Discover a beautifully curated collection of gourmet treats, premium fragrances, lifestyle essentials and indulgent surprises, elegantly presented in a statement leather trunk.',
    description:
      'Discover thoughtful luxury with the Trillion Joy Silver Hamper, a beautifully curated collection of gourmet treats, premium fragrances, lifestyle essentials and indulgent surprises, elegantly presented in a statement leather trunk. A gift designed to delight, impress and make every moment memorable.',
    trunks: 1,
    trunkLabel: 'One luxury trunk',
    packagingNote: 'The Silver Package will be delivered in a Trunk box like this one.',
    identity: 'Thoughtful Indulgence',
    accent: '#A9ADB1',
    hamper: { src: silverHamper, srcSm: silverHamper800, w: 1442, h: 847, cutout: true, alt: 'The Trillion Joy Silver hamper: an open leather trunk filled with shortbread, teas, preserves, fragrances, Veuve Clicquot champagne, a coffee maker and wellness gifts, finished with a red bow' },
    hamperAlt: { src: silverHamperAlt, srcSm: silverHamperAlt800, w: 1288, h: 753, cutout: true, alt: 'Alternative view of the Silver hamper contents arranged in the open trunk' },
    scene: { src: silverScene, srcSm: silverScene800, w: 1671, h: 941, alt: 'The Silver hamper presented in a grand hall with festive decoration' },
    packaging: { src: silverPackaging, w: 726, h: 453, cutout: true, alt: 'The closed forest-green Silver presentation trunk with brass clasp and corner protectors', caption: 'Silver — one luxury trunk' },
    products: SILVER_PRODUCTS,
  },
  {
    slug: 'gold',
    name: 'Gold',
    tier: 'Tier 2',
    price: 2_500_000,
    tagline: 'An Abundance of Extraordinary.',
    summary:
      'An abundance of extraordinary. A lavishly curated hamper of premium household essentials, gourmet indulgences and exquisite lifestyle gifts.',
    description:
      'A lavishly curated hamper of premium household essentials, gourmet indulgences and exquisite lifestyle gifts. The Gold package transforms the art of gifting into a celebration of abundance, sophistication and exceptional taste.',
    trunks: 2,
    trunkLabel: 'Two luxury trunks',
    packagingNote: 'The Gold Package will be delivered in two Trunk boxes like these.',
    identity: 'Extraordinary Abundance',
    accent: '#C7A34B',
    hamper: { src: goldHamper, srcSm: goldHamper800, w: 1528, h: 984, cutout: true, alt: 'The Trillion Joy Gold hamper across two open trunks: fragrances, an iPad, a JBL speaker, a humidifier, a coffee maker, preserves and confectionery' },
    hamperAlt: { src: goldHamperAlt, srcSm: goldHamperAlt800, w: 1224, h: 788, cutout: true, alt: 'Alternative view of the two Gold hamper trunks and their contents' },
    packaging: { src: goldPackaging, srcSm: goldPackaging800, w: 972, h: 961, cutout: true, alt: 'Two stacked forest-green Gold presentation trunks with gold clasps and corners', caption: 'Gold — two luxury trunks' },
    products: GOLD_PRODUCTS,
  },
  {
    slug: 'diamond',
    name: 'Diamond',
    tier: 'Tier 3',
    price: 5_000_000,
    tagline: 'Luxury Beyond Limits.',
    summary:
      'Luxury beyond limits. Created for those who appreciate the extraordinary, the Diamond Collection brings together an exquisite selection of premium gifts, indulgent treats and luxury essentials.',
    description:
      'Created for those who appreciate the extraordinary, the Diamond Collection brings together an exquisite selection of premium gifts, indulgent treats and luxury essentials. A statement of distinction, reserved for those who expect nothing but the finest.',
    trunks: 3,
    trunkLabel: 'Three luxury trunks',
    packagingNote: 'The Diamond Package will be delivered in three Trunk boxes like these.',
    identity: 'Luxury Beyond Limits',
    accent: '#D9DEE3',
    hamper: { src: diamondHamper, srcSm: diamondHamper800, w: 1600, h: 913, cutout: true, alt: 'The Trillion Joy Diamond hamper across three open green trunks: Apple iPad, Apple Watch, AirPods Max, JBL speaker, laptop bag, kitchen appliances, fragrances, Dom Pérignon and fine foods' },
    hamperAlt: { src: diamondHamperAlt, srcSm: diamondHamperAlt800, w: 1312, h: 752, cutout: true, alt: 'Alternative view of the three Diamond hamper trunks and their contents' },
    packaging: { src: diamondPackaging, w: 809, h: 1073, cutout: true, alt: 'Three stacked forest-green Diamond presentation trunks with gold clasps and corners', caption: 'Diamond — three luxury trunks' },
    products: DIAMOND_PRODUCTS,
  },
]

export const getCollection = (slug: CollectionSlug) => COLLECTIONS.find((c) => c.slug === slug)!

export const BUSINESS = {
  phone: '08140880218',
  phoneIntl: '2348140880218',
  email: 'Info@Trillionjoy.ng',
  website: 'trillionjoy.ng',
  siteUrl: 'https://lux.trillionjoy.ng',
  mainSiteUrl: 'https://trillionjoy.ng',
}

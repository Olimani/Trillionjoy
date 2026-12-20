/**
 * Product inventories — transcribed verbatim from
 * "The All New Trillion Joy Hamper Collection.pdf"
 *   Silver  → page 5  (28 items)
 *   Gold    → page 8  (20 items)
 *   Diamond → page 11 (42 items)
 *
 * Product names are kept exactly as printed in the brochure, including
 * unusual spellings (e.g. "BL Charge 6 Bluetooth Speaker" in Gold).
 * Categories are for website navigation only; they never move an item
 * between collections.
 */

export type CategoryId =
  | 'gourmet'
  | 'tea'
  | 'champagne'
  | 'fragrance'
  | 'tech'
  | 'wellness'
  | 'home'
  | 'accessories'
  | 'presentation'

export interface Category {
  id: CategoryId
  label: string
}

export const CATEGORIES: Category[] = [
  { id: 'gourmet', label: 'Gourmet & Confectionery' },
  { id: 'tea', label: 'Tea, Coffee & Fine Preserves' },
  { id: 'champagne', label: 'Champagne & Spirits' },
  { id: 'fragrance', label: 'Fragrances & Personal Care' },
  { id: 'tech', label: 'Technology & Electronics' },
  { id: 'wellness', label: 'Wellness & Lifestyle' },
  { id: 'home', label: 'Home & Kitchen' },
  { id: 'accessories', label: 'Luxury Accessories' },
  { id: 'presentation', label: 'Presentation & Packaging' },
]

export interface Product {
  /** Position in the brochure list (1-based) */
  n: number
  name: string
  category: CategoryId
}

type Row = [name: string, category: CategoryId]

const build = (rows: Row[]): Product[] =>
  rows.map(([name, category], i) => ({ n: i + 1, name, category }))

export const SILVER_PRODUCTS = build([
  ['Walkers Shortbread Selection', 'gourmet'],
  ['M&S Turkish Delight', 'gourmet'],
  ['Harrods Dark Chocolate Raspberry & Coconut Biscuits', 'gourmet'],
  ['Cartwright & Butler Caramelised Biscuit Truffles', 'gourmet'],
  ['Ginger Biscuits', 'gourmet'],
  ['Whisky Fudge', 'gourmet'],
  ['Chocolate Cookies', 'gourmet'],
  ['Nutella & Go', 'gourmet'],
  ['Ferrero Rocher Cone', 'gourmet'],
  ['English Breakfast Tea', 'tea'],
  ['Harrods Green Tea', 'tea'],
  ['Afternoon Ceylon Tea', 'tea'],
  ['Rich Roast Coffee', 'tea'],
  ['Harrods Lemon & Honey Marmalade', 'tea'],
  ['Fortnum & Mason Strawberry Preserve', 'tea'],
  ['Veuve Clicquot Champagne', 'champagne'],
  ['Panache Angel Dust', 'fragrance'],
  ['Armaf Club de Nuit Oud', 'fragrance'],
  ['Ferragamo Intense Gift Set', 'fragrance'],
  ['Coffee Maker', 'home'],
  ['MagSafe Power Bank', 'tech'],
  ['Blood Pressure Monitor', 'wellness'],
  ['Eye Massager', 'wellness'],
  ['Neck Massage Pillow', 'wellness'],
  ['Executive Journal and Pen Gift Set', 'accessories'],
  ['Intense Candle', 'wellness'],
  ['Reed Diffuser', 'wellness'],
  ['Leather Luxury Trunk with Gold Hardware', 'presentation'],
])

export const GOLD_PRODUCTS = build([
  ['Al Haramain Amber Oud Collection Set', 'fragrance'],
  ['Ferragamo Intense Leather Set', 'fragrance'],
  ['Tom Ford Black Orchid', 'fragrance'],
  ['BL Charge 6 Bluetooth Speaker', 'tech'],
  ['Apple iPad 11th Gen (A16)', 'tech'],
  ['Eye Massager', 'wellness'],
  ['Humidifier', 'wellness'],
  ['Reed Diffuser', 'wellness'],
  ['Walkers Shortbread', 'gourmet'],
  ['M&S Turkish Delight', 'gourmet'],
  ['Ferrero Rocher Cone', 'gourmet'],
  ['Cartwright & Butler English Breakfast Teabag Caddy', 'tea'],
  ['Fortnum & Mason Strawberry Preserve', 'tea'],
  ['Fortnum & Mason Ginger Preserve', 'tea'],
  ['Harrods Lemon & Honey Marmalade', 'tea'],
  ['Best-in Instant Rich Roast Coffee', 'tea'],
  ['Electric Coffee Maker', 'home'],
  ['Neck Massage Pillow', 'wellness'],
  ['Executive Journal Gift Set', 'accessories'],
  ['Two Leather Luxury Trunk with Gold Hardware', 'presentation'],
])

export const DIAMOND_PRODUCTS = build([
  ['Ferrero Collection', 'gourmet'],
  ['Ferrero Rocher Cone', 'gourmet'],
  ['Harrods Dark Chocolate Raspberry & Coconut Biscuits', 'gourmet'],
  ['M&S Turkish Delight', 'gourmet'],
  ['Walkers Shortbread', 'gourmet'],
  ['Cartwright & Butler Caramelised Biscuit Truffles', 'gourmet'],
  ['Fox’s Chocolate Cookies', 'gourmet'],
  ['Nutella & Go', 'gourmet'],
  ['Whisky Fudge', 'gourmet'],
  ['Ginger Biscuits', 'gourmet'],
  ['Rich Roast Coffee', 'tea'],
  ['Breakfast Tea Caddy', 'tea'],
  ['Harrods Afternoon Ceylon Tea', 'tea'],
  ['Harrods 175th Anniversary Green Tea', 'tea'],
  ['Fortnum & Mason Strawberry Preserve', 'tea'],
  ['Harrods Lemon & Honey Marmalade', 'tea'],
  ['Tom Ford Ombré Leather', 'fragrance'],
  ['Armaf Club de Nuit Oud 1', 'fragrance'],
  ['Al Haramain Collection', 'fragrance'],
  ['Khadlaj Panache Angel Dust', 'fragrance'],
  ['Fomo Dubai Pistachio Bliss', 'gourmet'],
  ['Ferragamo Intense Leather', 'fragrance'],
  ['Bath & Body Works Japanese Cherry Blossom Candle', 'wellness'],
  ['Reed Diffuser', 'wellness'],
  ['The Hand Care Set', 'fragrance'],
  ['Ultrasonic Humidifier', 'wellness'],
  ['Rechargeable Neck Massage Pillow', 'wellness'],
  ['Eye Massager', 'wellness'],
  ['Blood Pressure Monitor', 'wellness'],
  ['Apple iPad 11th Generation', 'tech'],
  ['Apple Watch Series 12', 'tech'],
  ['Apple AirPods Max 2', 'tech'],
  ['JBL Charge 6 Speaker', 'tech'],
  ['Apple MagSafe Power Bank', 'tech'],
  ['Executive Journal Gift Set', 'accessories'],
  ['Luxury Men’s Executive Laptop Bag', 'accessories'],
  ['Silver Crest Breakfast Maker', 'home'],
  ['Electric Coffee Maker', 'home'],
  ['Digital Air Fryer', 'home'],
  ['Dom Pérignon Champagne', 'champagne'],
  ['Casamigos Reposado Tequila', 'champagne'],
  ['Olive Green Luxury Trunk', 'presentation'],
])

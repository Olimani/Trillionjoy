import { motion, AnimatePresence } from 'motion/react'
import { CATEGORIES, type Product } from '../data/products'

const label = (id: Product['category']) => CATEGORIES.find((c) => c.id === id)!.label

export function highlight(text: string, q: string) {
  if (!q) return text
  const i = text.toLowerCase().indexOf(q.toLowerCase())
  if (i < 0) return text
  return (
    <>
      {text.slice(0, i)}
      <mark className="bg-gold/35 text-inherit">{text.slice(i, i + q.length)}</mark>
      {text.slice(i + q.length)}
    </>
  )
}

export function ProductCard({ p, query = '', showCategory = true }: { p: Product; query?: string; showCategory?: boolean }) {
  return (
    <motion.li
      layout="position"
      initial={{ opacity: 0, y: 8 }}
      animate={{ opacity: 1, y: 0 }}
      exit={{ opacity: 0 }}
      transition={{ duration: 0.3 }}
      className="group relative flex gap-4 sm:min-h-[92px] border border-line bg-ivory px-5 py-4 transition-[border-color,box-shadow,transform] duration-300 hover:-translate-y-0.5 hover:border-gold hover:shadow-[0_14px_30px_-22px_rgba(16,41,30,0.6)]"
    >
      <span className="w-6 shrink-0 pt-0.5 font-serif text-[15px] italic text-gold tabular-nums">{String(p.n).padStart(2, '0')}</span>
      <span className="min-w-0">
        <span className="block text-[15px] font-semibold leading-snug text-ink">{highlight(p.name, query)}</span>
        {showCategory && <span className="mt-1.5 block text-[12px] text-stone">{label(p.category)}</span>}
      </span>
    </motion.li>
  )
}

/** Flat grid of every listed item, in brochure order */
export default function ProductGrid({ products, query = '' }: { products: Product[]; query?: string }) {
  return (
    <ul className="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
      <AnimatePresence initial={false}>
        {products.map((p) => (
          <ProductCard key={p.n} p={p} query={query} />
        ))}
      </AnimatePresence>
    </ul>
  )
}

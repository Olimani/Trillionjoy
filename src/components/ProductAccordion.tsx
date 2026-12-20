import { useMemo, useState } from 'react'
import { AnimatePresence, motion } from 'motion/react'
import { ChevronDown, LayoutGrid, List, Search, X } from 'lucide-react'
import { CATEGORIES, type CategoryId, type Product } from '../data/products'
import ProductGrid, { ProductCard } from './ProductGrid'

/**
 * Inventory explorer: search, category filter, grouped accordion or full grid.
 * Purely a view over the collection's own product list — nothing is added, removed or moved.
 */
export default function ProductAccordion({ products, collectionName }: { products: Product[]; collectionName: string }) {
  const [query, setQuery] = useState('')
  const [cat, setCat] = useState<CategoryId | 'all'>('all')
  const [mode, setMode] = useState<'grouped' | 'all'>('grouped')
  const present = useMemo(() => CATEGORIES.filter((c) => products.some((p) => p.category === c.id)), [products])
  const [open, setOpen] = useState<Set<CategoryId>>(() => new Set(present.slice(0, 1).map((c) => c.id)))

  const q = query.trim()
  const filtered = products.filter((p) => (cat === 'all' || p.category === cat) && (!q || p.name.toLowerCase().includes(q.toLowerCase())))
  const searching = q.length > 0 || cat !== 'all'

  const toggle = (id: CategoryId) =>
    setOpen((s) => {
      const n = new Set(s)
      if (n.has(id)) n.delete(id)
      else n.add(id)
      return n
    })
  const allOpen = open.size === present.length

  return (
    <div>
      {/* Controls */}
      <div className="flex flex-col gap-4 lg:flex-row lg:items-center lg:justify-between">
        <label className="relative block w-full lg:max-w-sm">
          <span className="sr-only">Search the {collectionName} inventory</span>
          <Search className="pointer-events-none absolute left-4 top-1/2 size-4 -translate-y-1/2 text-stone" strokeWidth={1.5} />
          <input
            id={`search-${collectionName.toLowerCase()}`}
            type="search"
            value={query}
            onChange={(e) => setQuery(e.target.value)}
            placeholder={`Search ${products.length} items…`}
            className="field pl-11 pr-11"
            autoComplete="off"
          />
          {query && (
            <button type="button" onClick={() => setQuery('')} className="absolute right-2 top-1/2 grid size-9 -translate-y-1/2 place-items-center text-stone hover:text-ink" aria-label="Clear search">
              <X className="size-4" />
            </button>
          )}
        </label>
        <div className="flex items-center gap-2 self-start lg:self-auto">
          <div className="flex border border-line" role="group" aria-label="Inventory layout">
            <button
              type="button"
              onClick={() => setMode('grouped')}
              aria-pressed={mode === 'grouped'}
              className={`flex min-h-11 items-center gap-2 px-4 text-[12px] font-semibold uppercase tracking-[0.12em] ${mode === 'grouped' ? 'bg-forest text-cream' : 'text-stone hover:text-ink'}`}
            >
              <List className="size-4" strokeWidth={1.5} /> By category
            </button>
            <button
              type="button"
              onClick={() => setMode('all')}
              aria-pressed={mode === 'all'}
              className={`flex min-h-11 items-center gap-2 px-4 text-[12px] font-semibold uppercase tracking-[0.12em] ${mode === 'all' ? 'bg-forest text-cream' : 'text-stone hover:text-ink'}`}
            >
              <LayoutGrid className="size-4" strokeWidth={1.5} /> All items
            </button>
          </div>
        </div>
      </div>

      {/* Category chips */}
      <div className="no-scrollbar -mx-5 mt-5 flex gap-2 overflow-x-auto px-5 pb-1 sm:mx-0 sm:flex-wrap sm:px-0" role="group" aria-label="Filter by category">
        <Chip active={cat === 'all'} onClick={() => setCat('all')} label="All" count={products.length} />
        {present.map((c) => (
          <Chip key={c.id} active={cat === c.id} onClick={() => setCat(cat === c.id ? 'all' : c.id)} label={c.label} count={products.filter((p) => p.category === c.id).length} />
        ))}
      </div>

      <p className="mt-6 text-[13px] text-stone" aria-live="polite">
        {searching ? (
          <>
            Showing <strong className="text-ink">{filtered.length}</strong> of {products.length} listed items
          </>
        ) : (
          <>
            <strong className="text-ink">{products.length}</strong> listed items in the {collectionName} Collection
          </>
        )}
      </p>

      <div className="mt-5">
        {filtered.length === 0 ? (
          <div className="border border-dashed border-line px-6 py-12 text-center">
            <p className="font-serif text-2xl text-forest">No matching items</p>
            <p className="mt-2 text-[14px] text-stone">Try another word, or clear the filters.</p>
            <button type="button" onClick={() => { setQuery(''); setCat('all') }} className="btn-outline mt-5 text-forest">
              Clear filters
            </button>
          </div>
        ) : searching || mode === 'all' ? (
          <ProductGrid products={filtered} query={q} />
        ) : (
          <>
            <div className="mb-3 flex justify-end">
              <button
                type="button"
                onClick={() => setOpen(allOpen ? new Set() : new Set(present.map((c) => c.id)))}
                className="link-underline text-[12px] font-semibold uppercase tracking-[0.14em] text-forest"
              >
                {allOpen ? 'Collapse all' : 'Expand all'}
              </button>
            </div>
            <div className="border-t border-line">
              {present.map((c) => {
                const items = products.filter((p) => p.category === c.id)
                const isOpen = open.has(c.id)
                const panelId = `panel-${collectionName}-${c.id}`
                return (
                  <div key={c.id} className="border-b border-line">
                    <h3>
                      <button
                        type="button"
                        onClick={() => toggle(c.id)}
                        aria-expanded={isOpen}
                        aria-controls={panelId}
                        className="group flex w-full items-center justify-between gap-4 py-5 text-left"
                      >
                        <span className="flex items-baseline gap-4">
                          <span className="font-serif text-[1.55rem] leading-tight text-forest sm:text-[1.8rem]">{c.label}</span>
                          <span className="text-[13px] font-semibold text-stone tabular-nums">{items.length}</span>
                        </span>
                        <span className={`grid size-10 shrink-0 place-items-center border border-line transition-all duration-500 ease-lux group-hover:border-forest ${isOpen ? 'rotate-180 bg-forest text-cream' : 'text-forest'}`}>
                          <ChevronDown className="size-4" strokeWidth={1.5} />
                        </span>
                      </button>
                    </h3>
                    <AnimatePresence initial={false}>
                      {isOpen && (
                        <motion.div
                          id={panelId}
                          key="panel"
                          initial={{ height: 0, opacity: 0 }}
                          animate={{ height: 'auto', opacity: 1 }}
                          exit={{ height: 0, opacity: 0 }}
                          transition={{ duration: 0.45, ease: [0.22, 1, 0.36, 1] }}
                          className="overflow-hidden"
                        >
                          <ul className="grid gap-3 pb-6 sm:grid-cols-2 lg:grid-cols-3">
                            {items.map((p) => (
                              <ProductCard key={p.n} p={p} showCategory={false} />
                            ))}
                          </ul>
                        </motion.div>
                      )}
                    </AnimatePresence>
                  </div>
                )
              })}
            </div>
          </>
        )}
      </div>
    </div>
  )
}

function Chip({ active, onClick, label, count }: { active: boolean; onClick: () => void; label: string; count: number }) {
  return (
    <button
      type="button"
      onClick={onClick}
      aria-pressed={active}
      className={`flex min-h-10 shrink-0 items-center gap-2 border px-4 text-[13px] transition-colors ${
        active ? 'border-forest bg-forest text-cream' : 'border-line bg-ivory text-ink hover:border-forest'
      }`}
    >
      {label}
      <span className={`text-[11px] tabular-nums ${active ? 'text-gold-soft' : 'text-stone'}`}>{count}</span>
    </button>
  )
}

import { createContext, useCallback, useContext, useState, type ReactNode } from 'react'
import type { CollectionSlug } from '../data/collections'

interface OrderCtx {
  open: boolean
  slug: CollectionSlug
  openOrder: (slug?: CollectionSlug) => void
  closeOrder: () => void
}

const Ctx = createContext<OrderCtx | null>(null)

export function OrderProvider({ children }: { children: ReactNode }) {
  const [open, setOpen] = useState(false)
  const [slug, setSlug] = useState<CollectionSlug>('gold')
  const openOrder = useCallback((s?: CollectionSlug) => {
    if (s) setSlug(s)
    setOpen(true)
  }, [])
  const closeOrder = useCallback(() => setOpen(false), [])
  return <Ctx.Provider value={{ open, slug, openOrder, closeOrder }}>{children}</Ctx.Provider>
}

export function useOrder() {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('useOrder must be used inside OrderProvider')
  return ctx
}

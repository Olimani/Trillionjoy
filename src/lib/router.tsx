import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from 'react'
import type { CollectionSlug } from '../data/collections'

/**
 * Tiny router — two routes only, so no dependency needed.
 *   path mode (production): /  and  /collections/silver|gold|diamond
 *   hash mode (portable preview): #silver-collection etc.
 */
export type Route = { view: 'home' } | { view: 'collection'; slug: CollectionSlug }

const HASH_MODE = import.meta.env.VITE_ROUTER === 'hash'
const SLUGS: CollectionSlug[] = ['silver', 'gold', 'diamond']

function readRoute(): Route {
  if (HASH_MODE) {
    const m = location.hash.match(/^#(silver|gold|diamond)-collection$/)
    return m ? { view: 'collection', slug: m[1] as CollectionSlug } : { view: 'home' }
  }
  const m = location.pathname.match(/^\/collections\/([a-z]+)\/?$/)
  if (m && SLUGS.includes(m[1] as CollectionSlug)) return { view: 'collection', slug: m[1] as CollectionSlug }
  return { view: 'home' }
}

export function hrefFor(route: Route): string {
  if (route.view === 'home') return HASH_MODE ? '#top' : '/'
  return HASH_MODE ? `#${route.slug}-collection` : `/collections/${route.slug}`
}

interface RouterCtx {
  route: Route
  navigate: (route: Route, sectionId?: string) => void
  goToSection: (sectionId: string) => void
}

const Ctx = createContext<RouterCtx | null>(null)

const reduceMotion = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

function scrollToSection(id: string) {
  const el = document.getElementById(id)
  if (el) el.scrollIntoView({ behavior: reduceMotion() ? 'auto' : 'smooth', block: 'start' })
}

export function RouterProvider({ children }: { children: ReactNode }) {
  const [route, setRoute] = useState<Route>(readRoute)

  useEffect(() => {
    const onChange = () => {
      const next = readRoute()
      setRoute((prev) => {
        if (prev.view !== next.view || (prev.view === 'collection' && next.view === 'collection' && prev.slug !== next.slug)) {
          window.scrollTo({ top: 0 })
          return next
        }
        return prev
      })
    }
    window.addEventListener('popstate', onChange)
    window.addEventListener('hashchange', onChange)
    return () => {
      window.removeEventListener('popstate', onChange)
      window.removeEventListener('hashchange', onChange)
    }
  }, [])

  const navigate = useCallback((next: Route, sectionId?: string) => {
    const same = JSON.stringify(next) === JSON.stringify(readRoute())
    if (!same) {
      if (HASH_MODE) history.pushState(null, '', next.view === 'home' ? location.pathname + location.search : hrefFor(next))
      else history.pushState(null, '', hrefFor(next))
      setRoute(next)
    }
    if (sectionId) {
      // wait for the home view to render before scrolling
      requestAnimationFrame(() => requestAnimationFrame(() => scrollToSection(sectionId)))
    } else if (!same) {
      window.scrollTo({ top: 0 })
    }
  }, [])

  const goToSection = useCallback(
    (id: string) => {
      if (readRoute().view !== 'home') navigate({ view: 'home' }, id)
      else scrollToSection(id)
    },
    [navigate],
  )

  return <Ctx.Provider value={{ route, navigate, goToSection }}>{children}</Ctx.Provider>
}

export function useRouter() {
  const ctx = useContext(Ctx)
  if (!ctx) throw new Error('useRouter must be used inside RouterProvider')
  return ctx
}

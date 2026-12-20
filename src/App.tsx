import { MotionConfig } from 'motion/react'
import Navbar from './components/Navbar'
import Footer from './components/Footer'
import OrderModal from './components/OrderModal'
import Home from './pages/Home'
import Silver from './pages/Silver'
import Gold from './pages/Gold'
import Diamond from './pages/Diamond'
import { RouterProvider, useRouter } from './lib/router'
import { OrderProvider } from './lib/order'

const PAGES = { silver: Silver, gold: Gold, diamond: Diamond }

function View() {
  const { route } = useRouter()
  if (route.view === 'collection') {
    const Page = PAGES[route.slug]
    return <Page key={route.slug} />
  }
  return <Home />
}

export default function App() {
  return (
    <MotionConfig reducedMotion="user">
      <RouterProvider>
        <OrderProvider>
          <a href="#main" className="sr-only z-[100] bg-forest px-4 py-3 text-cream focus:not-sr-only focus:fixed focus:left-4 focus:top-4">
            Skip to content
          </a>
          <Navbar />
          <main id="main">
            <View />
          </main>
          <Footer />
          <OrderModal />
        </OrderProvider>
      </RouterProvider>
    </MotionConfig>
  )
}

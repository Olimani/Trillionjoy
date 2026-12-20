import { motion, useScroll, useTransform, useReducedMotion } from 'motion/react'
import { useRef } from 'react'
import heroImg from '../assets/images/hero-grand-hall-collection.webp'
import mobileImg from '../assets/images/silver-hamper-grand-hall-800.webp'
import { useRouter } from '../lib/router'

const ease = [0.22, 1, 0.36, 1] as const

export default function Hero() {
  const { goToSection } = useRouter()
  const ref = useRef<HTMLElement>(null)
  const reduce = useReducedMotion()
  const { scrollYProgress } = useScroll({ target: ref, offset: ['start start', 'end start'] })
  const y = useTransform(scrollYProgress, [0, 1], ['0%', reduce ? '0%' : '14%'])

  return (
    <section ref={ref} id="top" className="relative isolate flex min-h-[100svh] items-end overflow-hidden bg-forest-deep text-cream" aria-label="Introduction">
      <motion.div className="absolute inset-0 -z-10 origin-bottom md:scale-[1.26]" style={{ y }}>
        <picture className="block h-full w-full">
          <source media="(max-width: 767px)" srcSet={mobileImg} />
        <motion.img
          src={heroImg}
          width={1672}
          height={941}
          alt="Three Trillion Joy luxury hampers in forest-green trunks with gold hardware and red ribbons, presented in a grand hall"
          fetchPriority="high"
          className="h-full w-full object-cover object-[50%_70%]"
          initial={{ scale: 1.12, opacity: 0 }}
          animate={{ scale: 1, opacity: 1 }}
          transition={{ duration: 2.2, ease }}
        />
        </picture>
      </motion.div>
      <div className="absolute inset-0 -z-10 bg-gradient-to-t from-forest-deep via-forest-deep/55 to-black/25" />
      <div className="absolute inset-0 -z-10 bg-gradient-to-r from-forest-deep/80 via-forest-deep/20 to-transparent max-md:hidden" />

      <div className="container-lux pb-20 pt-36 sm:pb-24 lg:pb-28">
        <div className="max-w-[760px]">
          <motion.p className="eyebrow text-gold-soft" initial={{ opacity: 0, y: 16 }} animate={{ opacity: 1, y: 0 }} transition={{ delay: 0.5, duration: 1, ease }}>
            Trillion Joy presents
          </motion.p>
          <motion.h1
            className="display mt-6 text-[clamp(3rem,8.4vw,6.6rem)] uppercase"
            initial={{ opacity: 0, y: 30 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ delay: 0.7, duration: 1.2, ease }}
          >
            The art of giving,{' '}
            <em className="font-normal normal-case italic text-gold-soft">elevated.</em>
          </motion.h1>
          <motion.p
            className="mt-7 max-w-[560px] text-[17px] leading-relaxed text-cream/85 sm:text-[18px]"
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ delay: 1, duration: 1, ease }}
          >
            Discover an extraordinary collection of thoughtfully curated luxury hampers, exquisite indulgences and premium lifestyle gifts, beautifully
            presented to create lasting impressions.
          </motion.p>
          <motion.div
            className="mt-10 flex flex-col gap-3 sm:flex-row sm:gap-4"
            initial={{ opacity: 0, y: 20 }}
            animate={{ opacity: 1, y: 0 }}
            transition={{ delay: 1.2, duration: 1, ease }}
          >
            <button type="button" onClick={() => goToSection('collections')} className="btn-gold">
              Explore the Collection
            </button>
            <button type="button" onClick={() => goToSection('about')} className="btn-ghost-light">
              Discover Trillion Joy
            </button>
          </motion.div>
        </div>
      </div>

      <motion.button
        type="button"
        onClick={() => goToSection('about')}
        className="absolute bottom-7 right-6 hidden flex-col items-center gap-3 text-cream/70 hover:text-cream sm:flex lg:right-12"
        aria-label="Scroll to introduction"
        initial={{ opacity: 0 }}
        animate={{ opacity: 1 }}
        transition={{ delay: 2 }}
      >
        <span className="eyebrow text-[10px] [writing-mode:vertical-rl]">Scroll</span>
        <span className="relative h-14 w-px overflow-hidden bg-cream/25">
          <motion.span
            className="absolute inset-x-0 top-0 h-1/2 bg-gold"
            animate={reduce ? undefined : { y: ['-100%', '200%'] }}
            transition={{ duration: 2.2, repeat: Infinity, ease: 'easeInOut' }}
          />
        </span>
      </motion.button>
    </section>
  )
}

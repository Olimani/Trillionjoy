import { motion, type HTMLMotionProps } from 'motion/react'
import type { Img } from '../data/collections'
import logoWhite from '../assets/logos/logo-white.webp'
import logoBlack from '../assets/logos/logo-black.webp'

/** Fade-and-rise on scroll. Respects reduced motion via <MotionConfig reducedMotion="user">. */
export function Reveal({ delay = 0, y = 28, ...rest }: HTMLMotionProps<'div'> & { delay?: number; y?: number }) {
  return (
    <motion.div
      initial={{ opacity: 0, y }}
      whileInView={{ opacity: 1, y: 0 }}
      viewport={{ once: true, margin: '0px 0px -12% 0px' }}
      transition={{ duration: 0.9, delay, ease: [0.22, 1, 0.36, 1] }}
      {...rest}
    />
  )
}

/** Official brochure logo (star mark + wordmark). Proportions untouched. */
export function Logo({ tone = 'dark', className = '' }: { tone?: 'dark' | 'light'; className?: string }) {
  return (
    <img
      src={tone === 'light' ? logoWhite : logoBlack}
      width={688}
      height={486}
      alt="Trillion Joy"
      className={`h-auto ${className}`}
      decoding="async"
    />
  )
}

export function Picture({
  img,
  className = '',
  eager = false,
  sizes = '(max-width: 768px) 100vw, 60vw',
}: {
  img: Img
  className?: string
  eager?: boolean
  sizes?: string
}) {
  return (
    <img
      src={img.src}
      srcSet={img.srcSm ? `${img.srcSm} 800w, ${img.src} ${img.w}w` : undefined}
      sizes={img.srcSm ? sizes : undefined}
      width={img.w}
      height={img.h}
      alt={img.alt}
      loading={eager ? 'eager' : 'lazy'}
      fetchPriority={eager ? 'high' : undefined}
      decoding="async"
      className={className}
    />
  )
}

/** Four-point star echoing the logo, used sparingly as a divider */
export function Star({ className = '' }: { className?: string }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M12 0c.6 6.4 2.6 10.4 12 12-9.4 1.6-11.4 5.6-12 12-.6-6.4-2.6-10.4-12-12C9.4 10.4 11.4 6.4 12 0Z" />
    </svg>
  )
}

export function SectionHeading({
  eyebrow,
  title,
  intro,
  align = 'left',
  tone = 'dark',
}: {
  eyebrow: string
  title: string
  intro?: string
  align?: 'left' | 'center'
  tone?: 'dark' | 'light'
}) {
  const center = align === 'center'
  return (
    <Reveal className={center ? 'mx-auto max-w-3xl text-center' : 'max-w-3xl'}>
      <p className={`eyebrow ${tone === 'light' ? 'text-gold-soft' : 'text-claret'}`}>{eyebrow}</p>
      <h2 className={`display mt-5 text-[clamp(2.4rem,5vw,4.2rem)] ${tone === 'light' ? 'text-cream' : 'text-forest'}`}>{title}</h2>
      {intro && (
        <p className={`mt-6 text-[17px] leading-relaxed ${center ? 'mx-auto' : ''} max-w-2xl ${tone === 'light' ? 'text-cream/75' : 'text-stone'}`}>
          {intro}
        </p>
      )}
    </Reveal>
  )
}

/** WhatsApp glyph (Lucide has no brand icons) */
export function WhatsAppIcon({ className = 'size-5' }: { className?: string }) {
  return (
    <svg viewBox="0 0 24 24" aria-hidden="true" className={className} fill="currentColor">
      <path d="M12.04 2C6.58 2 2.13 6.45 2.13 11.91c0 1.75.46 3.45 1.32 4.95L2.05 22l5.25-1.38a9.9 9.9 0 0 0 4.74 1.21h.01c5.46 0 9.91-4.45 9.91-9.91A9.85 9.85 0 0 0 12.04 2Zm5.8 14.1c-.24.68-1.42 1.3-1.96 1.35-.5.05-.97.23-3.27-.68-2.76-1.09-4.5-3.92-4.64-4.1-.13-.18-1.1-1.47-1.1-2.8 0-1.33.7-1.99.95-2.26.24-.27.53-.34.71-.34l.51.01c.16 0 .39-.06.6.46.24.56.8 1.94.87 2.08.07.14.12.3.02.48-.09.18-.14.3-.27.46l-.41.48c-.14.14-.28.29-.12.56.16.27.71 1.17 1.52 1.9 1.05.93 1.93 1.22 2.2 1.36.27.14.43.11.59-.07.16-.18.68-.79.86-1.06.18-.27.36-.23.6-.14.25.09 1.58.75 1.85.88.27.14.45.2.52.32.06.11.06.66-.17 1.33Z" />
    </svg>
  )
}

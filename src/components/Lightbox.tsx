import { useCallback, useEffect, useRef } from 'react'
import { AnimatePresence, motion } from 'motion/react'
import { ChevronLeft, ChevronRight, X } from 'lucide-react'
import type { Img } from '../data/collections'

export default function Lightbox({
  images,
  index,
  onClose,
  onIndex,
}: {
  images: Img[]
  index: number | null
  onClose: () => void
  onIndex: (i: number) => void
}) {
  const open = index !== null
  const closeRef = useRef<HTMLButtonElement>(null)
  const go = useCallback(
    (d: number) => {
      if (index === null) return
      onIndex((index + d + images.length) % images.length)
    },
    [index, images.length, onIndex],
  )

  useEffect(() => {
    if (!open) return
    const prevFocus = document.activeElement as HTMLElement | null
    closeRef.current?.focus()
    document.body.style.overflow = 'hidden'
    const onKey = (e: KeyboardEvent) => {
      if (e.key === 'Escape') onClose()
      if (e.key === 'ArrowRight') go(1)
      if (e.key === 'ArrowLeft') go(-1)
    }
    window.addEventListener('keydown', onKey)
    return () => {
      window.removeEventListener('keydown', onKey)
      document.body.style.overflow = ''
      prevFocus?.focus()
    }
  }, [open, go, onClose])

  const img = index !== null ? images[index] : null

  return (
    <AnimatePresence>
      {img && (
        <motion.div
          role="dialog"
          aria-modal="true"
          aria-label="Image viewer"
          className="fixed inset-0 z-[80] flex flex-col bg-forest-deep/97 text-cream"
          initial={{ opacity: 0 }}
          animate={{ opacity: 1 }}
          exit={{ opacity: 0 }}
          transition={{ duration: 0.3 }}
        >
          <div className="flex items-center justify-between px-5 py-4 sm:px-8">
            <p className="eyebrow text-[10px] text-cream/60 tabular-nums">
              {index! + 1} / {images.length}
            </p>
            <button ref={closeRef} type="button" onClick={onClose} className="grid size-11 place-items-center hover:text-gold-soft" aria-label="Close image viewer">
              <X className="size-6" strokeWidth={1.5} />
            </button>
          </div>

          <div className="relative flex min-h-0 flex-1 items-center justify-center px-4 sm:px-20" onClick={onClose}>
            <AnimatePresence mode="wait">
              <motion.figure
                key={img.src}
                className="flex max-h-full flex-col items-center"
                initial={{ opacity: 0, scale: 0.97 }}
                animate={{ opacity: 1, scale: 1 }}
                exit={{ opacity: 0, scale: 0.98 }}
                transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
                onClick={(e) => e.stopPropagation()}
              >
                <img
                  src={img.src}
                  width={img.w}
                  height={img.h}
                  alt={img.alt}
                  className={`max-h-[70vh] w-auto object-contain ${img.cutout ? 'rounded-sm bg-[radial-gradient(ellipse_at_center,#f6f2e9,#ddd4c2)] p-4 sm:p-8' : ''}`}
                />
                <figcaption className="mt-4 max-w-2xl text-center text-[14px] text-cream/75">{img.caption ?? img.alt}</figcaption>
              </motion.figure>
            </AnimatePresence>
            {images.length > 1 && (
              <>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation()
                    go(-1)
                  }}
                  className="absolute left-2 top-1/2 grid size-12 -translate-y-1/2 place-items-center border border-cream/25 bg-forest-deep/60 hover:border-gold sm:left-6"
                  aria-label="Previous image"
                >
                  <ChevronLeft className="size-5" strokeWidth={1.5} />
                </button>
                <button
                  type="button"
                  onClick={(e) => {
                    e.stopPropagation()
                    go(1)
                  }}
                  className="absolute right-2 top-1/2 grid size-12 -translate-y-1/2 place-items-center border border-cream/25 bg-forest-deep/60 hover:border-gold sm:right-6"
                  aria-label="Next image"
                >
                  <ChevronRight className="size-5" strokeWidth={1.5} />
                </button>
              </>
            )}
          </div>

          {images.length > 1 && (
            <div className="no-scrollbar flex justify-center gap-2 overflow-x-auto px-5 py-5">
              {images.map((t, i) => (
                <button
                  key={t.src}
                  type="button"
                  onClick={() => onIndex(i)}
                  className={`h-14 w-20 shrink-0 overflow-hidden bg-cream-deep ring-1 transition ${i === index ? 'ring-gold' : 'opacity-50 ring-transparent hover:opacity-90'}`}
                  aria-label={`Show image ${i + 1}`}
                  aria-current={i === index ? 'true' : undefined}
                >
                  <img src={t.srcSm ?? t.src} alt="" className="h-full w-full object-contain" loading="lazy" />
                </button>
              ))}
            </div>
          )}
        </motion.div>
      )}
    </AnimatePresence>
  )
}

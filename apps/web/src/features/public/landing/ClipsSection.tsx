import { motion, useInView, useReducedMotion } from 'motion/react'
import { useEffect, useRef, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { cn } from '../../../lib/cn.ts'
import { SectionHeading } from './Section.tsx'

const CLIPS = ['calendar', 'inbox', 'hub'] as const
type Clip = (typeof CLIPS)[number]

/**
 * Real screen recordings of the app (D-236), recorded by scripts/record-landing-clips.mjs from the
 * fictional demo workspace. They play only while on screen and roll on to the next; for reduced
 * motion they wait for the visitor to press play.
 */
export function ClipsSection() {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const frame = useRef<HTMLDivElement>(null)
  const video = useRef<HTMLVideoElement>(null)
  const inView = useInView(frame, { amount: 0.35 })
  const [clip, setClip] = useState<Clip>('calendar')
  const [progress, setProgress] = useState(0)
  const k = (key: string) => t(`public.landing.clips.${key}` as never) as string

  useEffect(() => {
    const el = video.current
    if (!el || reduced) return
    if (inView) void el.play().catch(() => undefined)
    else el.pause()
  }, [inView, reduced])

  return (
    <section
      aria-labelledby="clips-title"
      className="mx-auto max-w-6xl px-5 py-24 md:px-8 md:py-28"
    >
      <SectionHeading id="clips-title" title={k('title')} lead={k('lead')} />
      <div className="mt-10 flex flex-wrap gap-2" role="tablist" aria-label={k('title')}>
        {CLIPS.map((key) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={key === clip}
            aria-controls="clip-panel"
            onClick={() => {
              setClip(key)
              setProgress(0)
            }}
            className={cn(
              'relative overflow-hidden rounded-full border px-4 py-1.5 text-[13px] font-medium transition-colors',
              key === clip
                ? 'border-white/40 text-fg'
                : 'border-white/10 text-fg-muted hover:text-fg',
            )}
          >
            {key === clip && !reduced && (
              <span
                aria-hidden
                className="absolute inset-y-0 start-0 bg-white/10"
                style={{ width: `${progress * 100}%` }}
              />
            )}
            <span className="relative">{k(`tabs.${key}`)}</span>
          </button>
        ))}
      </div>

      <motion.div
        ref={frame}
        id="clip-panel"
        role="tabpanel"
        initial={reduced ? false : { opacity: 0, y: 40, scale: 0.97 }}
        whileInView={{ opacity: 1, y: 0, scale: 1 }}
        viewport={{ once: true, margin: '-80px' }}
        transition={{ duration: 0.8, ease: [0.22, 1, 0.36, 1] }}
        className="relative mt-6 overflow-hidden rounded-[14px] border border-white/10 bg-[#0b0f17] shadow-[0_40px_120px_-30px_rgb(245_158_11/0.35)]"
      >
        <video
          key={clip}
          ref={video}
          className="block aspect-[16/10] h-auto w-full"
          poster={`/landing/clip-${clip}.jpg`}
          muted
          playsInline
          preload={inView ? 'auto' : 'none'}
          autoPlay={inView && !reduced}
          controls={reduced ?? false}
          aria-label={t('public.landing.clips.label', { caption: k(`captions.${clip}`) })}
          onTimeUpdate={(event) => {
            const el = event.currentTarget
            if (el.duration) setProgress(el.currentTime / el.duration)
          }}
          onEnded={() => {
            setClip(CLIPS[(CLIPS.indexOf(clip) + 1) % CLIPS.length] ?? 'calendar')
            setProgress(0)
          }}
        >
          <source src={`/landing/clip-${clip}.webm`} type="video/webm" />
          <source src={`/landing/clip-${clip}.mp4`} type="video/mp4" />
        </video>
        <p className="absolute start-4 bottom-4 rounded-full bg-[#0b0f17]/85 px-3 py-1 text-[12px] text-white">
          {k(`captions.${clip}`)}
        </p>
      </motion.div>
    </section>
  )
}

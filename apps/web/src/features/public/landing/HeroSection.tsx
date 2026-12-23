import { ArrowRight } from 'lucide-react'
import { motion, useReducedMotion, useScroll, useTransform } from 'motion/react'
import { useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../../../components/ui/Button.tsx'
import { DemoButton } from './DemoButton.tsx'
import { HeroStory } from './HeroStory.tsx'

const EASE = [0.22, 1, 0.36, 1] as const

/** Splits a line into words that rise and sharpen in one after another. */
function RisingWords({
  text,
  delay = 0,
  className,
}: {
  text: string
  delay?: number
  className?: string
}) {
  const reduced = useReducedMotion()
  return (
    <span aria-hidden className={className}>
      {text.split(' ').map((word, i) => (
        <motion.span
          key={`${word}-${i}`}
          className="inline-block whitespace-pre"
          initial={reduced ? false : { opacity: 0, y: '0.45em', filter: 'blur(8px)' }}
          animate={{ opacity: 1, y: 0, filter: 'blur(0px)' }}
          transition={{ duration: 0.7, delay: delay + i * 0.07, ease: EASE }}
        >
          {word}{' '}
        </motion.span>
      ))}
    </span>
  )
}

/**
 * Landing hero (D-236): the headline rises in word by word, the two ways in, then the product
 * story window tilts up and settles flat as it scrolls into view and plays the post's journey.
 */
export function HeroSection({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const shotRef = useRef<HTMLDivElement>(null)
  const { scrollYProgress } = useScroll({ target: shotRef, offset: ['start end', 'center center'] })
  const rotateX = useTransform(scrollYProgress, [0, 1], [18, 0])
  const scale = useTransform(scrollYProgress, [0, 1], [0.94, 1])
  const line1 = t('public.landing.hero.line1')
  const line2 = t('public.landing.hero.line2')

  return (
    <section
      aria-labelledby="hero-title"
      className="overflow-hidden px-5 pt-16 pb-16 md:px-8 md:pt-24 md:pb-24"
    >
      <div className="mx-auto flex max-w-3xl flex-col items-center text-center">
        <h1
          id="hero-title"
          aria-label={`${line1} ${line2}`}
          className="hero-title text-[clamp(2.4rem,6vw,4.4rem)] leading-[1.04] font-semibold tracking-[-0.035em] text-balance text-fg"
        >
          <RisingWords text={line1} />
          <RisingWords text={line2} delay={0.25} className="text-fg-muted" />
        </h1>
        <motion.p
          initial={reduced ? false : { opacity: 0, y: 12 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.7, delay: 0.55, ease: EASE }}
          className="mt-6 max-w-2xl text-[clamp(1rem,1.4vw,1.15rem)] leading-relaxed text-pretty text-fg-muted"
        >
          {t('public.landing.hero.subhead')}
        </motion.p>
        <motion.div
          initial={reduced ? false : { opacity: 0, y: 12 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.7, delay: 0.7, ease: EASE }}
          className="mt-8 flex flex-wrap items-center justify-center gap-3"
        >
          <Button asChild variant="primary" className="group h-11 px-5 text-[15px]">
            <Link to="/sign-up">
              {t('public.landing.hero.primaryCta')}
              <ArrowRight
                aria-hidden
                className="size-4 transition-transform group-hover:translate-x-0.5 rtl:-scale-x-100"
              />
            </Link>
          </Button>
          <DemoButton onClick={onDemo} label={t('public.landing.hero.demoCta')} />
        </motion.div>
        <p className="mt-4 text-xs text-fg-subtle">{t('public.landing.hero.demoNote')}</p>
      </div>

      <div ref={shotRef} className="mx-auto mt-14 max-w-5xl [perspective:1600px] md:mt-20">
        <motion.div
          style={reduced ? undefined : { rotateX, scale, transformOrigin: 'center top' }}
          initial={reduced ? false : { opacity: 0, y: 40 }}
          animate={{ opacity: 1, y: 0 }}
          transition={{ duration: 0.9, delay: 0.6, ease: EASE }}
        >
          <HeroStory />
        </motion.div>
      </div>
    </section>
  )
}

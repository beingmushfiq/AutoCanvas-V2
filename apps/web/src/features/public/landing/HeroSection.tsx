import { ArrowRight } from 'lucide-react'
import { motion, useReducedMotion, useScroll, useTransform } from 'motion/react'
import { useRef } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { Button } from '../../../components/ui/Button.tsx'
import { ProductShot } from './ProductShot.tsx'

/**
 * Landing hero (DESIGN_CONTRACT §9): a plain, confident headline and the two ways in, then the one
 * signature moment: the real product window tilts up and settles flat as it scrolls into view.
 */
export function HeroSection({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  const reduced = useReducedMotion()
  const shotRef = useRef<HTMLDivElement>(null)
  const { scrollYProgress } = useScroll({ target: shotRef, offset: ['start end', 'center center'] })
  const rotateX = useTransform(scrollYProgress, [0, 1], [22, 0])
  const scale = useTransform(scrollYProgress, [0, 1], [0.92, 1])
  const title = `${t('public.landing.hero.line1')} ${t('public.landing.hero.line2')}`

  return (
    <section
      aria-labelledby="hero-title"
      className="overflow-hidden px-5 pt-16 pb-10 md:px-8 md:pt-24"
    >
      <div className="mx-auto flex max-w-3xl flex-col items-center text-center">
        <h1
          id="hero-title"
          aria-label={title}
          className="hero-title text-[clamp(2.4rem,6vw,4.25rem)] leading-[1.04] font-semibold tracking-[-0.035em] text-balance text-fg"
        >
          {t('public.landing.hero.line1')}{' '}
          <span className="text-fg-muted">{t('public.landing.hero.line2')}</span>
        </h1>
        <p className="mt-6 max-w-2xl text-[clamp(1rem,1.4vw,1.15rem)] leading-relaxed text-pretty text-fg-muted">
          {t('public.landing.hero.subhead')}
        </p>
        <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
          <Button asChild variant="primary" className="h-11 px-5 text-[15px]">
            <Link to="/sign-up">
              {t('public.landing.hero.primaryCta')}
              <ArrowRight aria-hidden className="size-4 rtl:-scale-x-100" />
            </Link>
          </Button>
          <Button className="h-11 px-5 text-[15px]" onClick={onDemo}>
            {t('public.landing.hero.demoCta')}
          </Button>
        </div>
        <p className="mt-4 text-xs text-fg-subtle">{t('public.landing.hero.demoNote')}</p>
      </div>

      <div ref={shotRef} className="mx-auto mt-14 max-w-6xl [perspective:1600px] md:mt-20">
        <motion.div
          style={reduced ? undefined : { rotateX, scale, transformOrigin: 'center top' }}
          className="will-change-transform"
        >
          <ProductShot
            src="/landing/calendar.jpg"
            alt={t('public.landing.hero.shotAlt')}
            label={t('public.landing.hero.sample')}
            priority
          />
        </motion.div>
      </div>
    </section>
  )
}

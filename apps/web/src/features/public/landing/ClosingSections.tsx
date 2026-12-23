import { ArrowRight, Plus } from 'lucide-react'
import { AnimatePresence, motion, useReducedMotion } from 'motion/react'
import { useId, useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PLATFORM_FAQS } from '../../../app/seo/seoConfig.ts'
import { Button } from '../../../components/ui/Button.tsx'
import { DemoButton } from './DemoButton.tsx'

/** The plain-words answer to "what is AutoCanvas?", kept as one block for answer engines. */
export function IntroStatement() {
  const { t } = useTranslation()
  return (
    <section aria-labelledby="tldr-title" className="mx-auto max-w-4xl px-5 py-16 md:px-8 md:py-20">
      <h2 id="tldr-title" className="text-[13px] font-medium text-fg-subtle">
        {t('public.landing.tldrLabel')}
      </h2>
      <p className="mt-3 text-[clamp(1.3rem,2.4vw,1.85rem)] leading-[1.35] font-medium tracking-[-0.015em] text-balance text-fg">
        {t('public.landing.tldrBody')}
      </p>
    </section>
  )
}

/** One question; the answer opens with a height animation (instant for reduced motion). */
function FaqItem({ question, answer }: { question: string; answer: string }) {
  const [open, setOpen] = useState(false)
  const reduced = useReducedMotion()
  const id = useId()
  return (
    <div className="py-1">
      <h3>
        <button
          type="button"
          aria-expanded={open}
          aria-controls={id}
          onClick={() => setOpen((v) => !v)}
          className="group flex w-full items-center justify-between gap-6 py-3 text-start text-[15px] font-medium text-fg"
        >
          {question}
          <motion.span
            aria-hidden
            animate={{ rotate: open ? 45 : 0 }}
            transition={reduced ? { duration: 0 } : { type: 'spring', stiffness: 400, damping: 25 }}
            className="flex size-6 shrink-0 items-center justify-center rounded-full text-fg-subtle transition-colors group-hover:bg-surface-muted group-hover:text-fg"
          >
            <Plus className="size-4" />
          </motion.span>
        </button>
      </h3>
      <AnimatePresence initial={false}>
        {open && (
          <motion.div
            id={id}
            initial={{ height: 0, opacity: 0 }}
            animate={{ height: 'auto', opacity: 1 }}
            exit={{ height: 0, opacity: 0 }}
            transition={reduced ? { duration: 0 } : { duration: 0.3, ease: [0.22, 1, 0.36, 1] }}
            className="overflow-hidden"
          >
            <p className="max-w-2xl pb-4 text-[14px] leading-relaxed text-fg-muted">{answer}</p>
          </motion.div>
        )}
      </AnimatePresence>
    </div>
  )
}

export function FaqSection() {
  const { t } = useTranslation()
  return (
    <section aria-labelledby="faq-title" className="mx-auto max-w-3xl px-5 py-20 md:px-8 md:py-24">
      <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
        <h2
          id="faq-title"
          className="section-title text-[clamp(1.75rem,3vw,2.25rem)] leading-tight font-semibold tracking-[-0.03em] text-fg"
        >
          {t('public.landing.faqTitle')}
        </h2>
        <Link to="/faq" className="text-[13px] font-medium text-accent hover:underline">
          {t('public.landing.faqAll')} →
        </Link>
      </div>
      <div className="divide-y divide-border border-y border-border">
        {PLATFORM_FAQS.slice(0, 5).map((item) => (
          <FaqItem key={item.question} question={item.question} answer={item.answer} />
        ))}
      </div>
    </section>
  )
}

/** The last push: one line and the two ways in. */
export function FinalCta({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  return (
    <section
      aria-labelledby="final-cta-title"
      className="border-t border-border bg-surface px-5 py-20 md:px-8 md:py-24"
    >
      <div className="mx-auto flex max-w-3xl flex-col items-center text-center">
        <h2
          id="final-cta-title"
          className="section-title text-[clamp(1.9rem,4vw,3rem)] leading-[1.08] font-semibold tracking-[-0.03em] text-balance text-fg"
        >
          {t('public.landing.finalCta.title')}
        </h2>
        <p className="mt-4 max-w-xl text-[clamp(1rem,1.3vw,1.1rem)] leading-relaxed text-balance text-fg-muted">
          {t('public.landing.finalCta.lead')}
        </p>
        <div className="mt-8 flex flex-wrap items-center justify-center gap-3">
          <Button asChild variant="primary" className="group h-11 px-5 text-[15px]">
            <Link to="/sign-up">
              {t('public.landing.finalCta.primary')}
              <ArrowRight
                aria-hidden
                className="size-4 transition-transform group-hover:translate-x-0.5 rtl:-scale-x-100"
              />
            </Link>
          </Button>
          <DemoButton onClick={onDemo} label={t('public.landing.finalCta.demo')} />
        </div>
      </div>
    </section>
  )
}

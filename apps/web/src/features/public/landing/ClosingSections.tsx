import { ArrowRight, Plus } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { PLATFORM_FAQS } from '../../../app/seo/seoConfig.ts'
import { Reveal } from './Section.tsx'

/** The plain-words answer to "what is AutoCanvas?", kept as one block for answer engines. */
export function IntroStatement() {
  const { t } = useTranslation()
  return (
    <section aria-labelledby="tldr-title" className="mx-auto max-w-5xl px-5 pt-24 md:px-8 md:pt-28">
      <Reveal>
        <h2
          id="tldr-title"
          className="font-mono text-[11px] font-medium tracking-[0.18em] text-indigo-300/80 uppercase"
        >
          {t('public.landing.tldrLabel')}
        </h2>
        <p className="mt-6 text-[clamp(1.45rem,2.9vw,2.4rem)] leading-[1.25] font-medium tracking-[-0.025em] text-balance text-white/85">
          {t('public.landing.tldrBody')}
        </p>
      </Reveal>
    </section>
  )
}

export function FaqSection() {
  const { t } = useTranslation()
  return (
    <section aria-labelledby="faq-title" className="mx-auto max-w-4xl px-5 py-20 md:px-8 md:py-24">
      <Reveal className="mb-10 flex flex-wrap items-end justify-between gap-4">
        <h2
          id="faq-title"
          className="section-title text-[clamp(2rem,3.8vw,3rem)] leading-tight font-semibold tracking-[-0.04em] text-white"
        >
          {t('public.landing.faqTitle')}
        </h2>
        <Link to="/faq" className="text-sm font-medium text-indigo-300 hover:text-indigo-200">
          {t('public.landing.faqAll')} →
        </Link>
      </Reveal>
      <Reveal>
        <div className="divide-y divide-white/[0.08] border-y border-white/[0.08]">
          {PLATFORM_FAQS.slice(0, 5).map((item) => (
            <details key={item.question} className="group py-5">
              <summary className="flex cursor-pointer list-none items-center justify-between gap-6 text-[1.05rem] font-medium text-white marker:hidden">
                {item.question}
                <Plus
                  aria-hidden
                  className="size-5 shrink-0 text-white/40 transition-transform duration-300 group-open:rotate-45"
                />
              </summary>
              <p className="mt-3 max-w-3xl text-[0.95rem] leading-relaxed text-white/55">
                {item.answer}
              </p>
            </details>
          ))}
        </div>
      </Reveal>
    </section>
  )
}

/** The last push: one big line and the two ways in. */
export function FinalCta({ onDemo }: { onDemo: () => void }) {
  const { t } = useTranslation()
  return (
    <section
      aria-labelledby="final-cta-title"
      className="relative overflow-hidden px-5 pb-28 md:px-8 md:pb-36"
    >
      <div
        aria-hidden
        className="pointer-events-none absolute inset-x-0 bottom-0 mx-auto h-[28rem] max-w-5xl rounded-full bg-gradient-to-t from-fuchsia-600/25 via-indigo-600/15 to-transparent blur-3xl"
      />
      <Reveal className="relative mx-auto flex max-w-4xl flex-col items-center text-center">
        <h2
          id="final-cta-title"
          className="section-title text-[clamp(2.4rem,6vw,5rem)] leading-[0.98] font-semibold tracking-[-0.05em] text-balance text-white"
        >
          {t('public.landing.finalCta.title')}
        </h2>
        <p className="mt-6 max-w-xl text-[clamp(1rem,1.4vw,1.2rem)] leading-relaxed text-balance text-white/55">
          {t('public.landing.finalCta.lead')}
        </p>
        <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
          <Link
            to="/sign-up"
            className="inline-flex h-12 items-center gap-2 rounded-full bg-white px-6 text-[0.95rem] font-semibold text-[#05050c] shadow-[0_10px_40px_-8px_rgb(255_255_255/0.45)] transition hover:bg-white/90"
          >
            {t('public.landing.finalCta.primary')}
            <ArrowRight aria-hidden className="size-4" />
          </Link>
          <button
            type="button"
            onClick={onDemo}
            className="inline-flex h-12 items-center gap-2.5 rounded-full border border-white/15 bg-white/[0.05] px-6 text-[0.95rem] font-semibold text-white backdrop-blur transition hover:bg-white/[0.1]"
          >
            <span className="relative flex size-2">
              <span className="absolute inline-flex size-full animate-ping rounded-full bg-emerald-400 opacity-70" />
              <span className="relative inline-flex size-2 rounded-full bg-emerald-400" />
            </span>
            {t('public.landing.finalCta.demo')}
          </button>
        </div>
      </Reveal>
    </section>
  )
}

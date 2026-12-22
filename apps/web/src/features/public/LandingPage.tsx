import {
  ArrowRight,
  Check,
  Globe,
  MapPin,
  Megaphone,
  Newspaper,
  Sparkles,
  Users,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import {
  PLATFORM_FAQS,
  SITE_DESCRIPTION_DEFAULT,
  SITE_TITLE_DEFAULT,
  buildOrganizationGraph,
} from '../../app/seo/seoConfig.ts'
import { CanvasGridBackdrop, StaggerGrid, StaggerItem } from '../../components/motion/motion.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { usePageMeta } from '../../lib/hooks/usePageMeta.ts'
import { PublicLayout } from './PublicLayout.tsx'

/**
 * Public Editorial Studio landing page rendered at `/` for signed-out visitors.
 * Built for human clarity, fast LCP, AEO direct-answer extraction, and GEO citation readiness.
 */
export function LandingPage() {
  const { t } = useTranslation()

  usePageMeta({
    title: SITE_TITLE_DEFAULT,
    exactTitle: true,
    description: SITE_DESCRIPTION_DEFAULT,
    path: '/',
    index: true,
    jsonLd: buildOrganizationGraph(),
  })

  const pillars = [
    { key: 'social', icon: Newspaper },
    { key: 'ads', icon: Megaphone },
    { key: 'ai', icon: Sparkles },
    { key: 'websites', icon: Globe },
    { key: 'crm', icon: Users },
    { key: 'local', icon: MapPin },
  ] as const

  const principles = ['noWallet', 'aiBlock', 'realApis', 'isolation'] as const

  return (
    <PublicLayout>
      {/* Hero */}
      <CanvasGridBackdrop className="border-b border-border/80">
        <section className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28">
          <div className="max-w-3xl">
            <span className="inline-flex items-center gap-2 rounded-full border border-border bg-surface/90 px-3 py-1 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase shadow-card">
              <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
              {t('public.landing.eyebrow')}
            </span>

            <h1 className="font-editorial mt-6 text-[clamp(2.75rem,6vw,4.5rem)] leading-[1.03] text-fg">
              {t('public.landing.headline')}
            </h1>

            <p className="mt-6 max-w-2xl text-[17px] leading-relaxed text-fg-muted">
              {t('public.landing.subhead')}
            </p>

            <div className="mt-8 flex flex-wrap items-center gap-3">
              <Button asChild variant="primary">
                <Link to="/sign-up">
                  {t('public.landing.primaryCta')}
                  <ArrowRight aria-hidden className="size-4" />
                </Link>
              </Button>
              <Button asChild variant="secondary">
                <Link to="/sign-in">{t('public.landing.secondaryCta')}</Link>
              </Button>
            </div>
          </div>
        </section>
      </CanvasGridBackdrop>

      {/* TL;DR Direct-Answer Block (AEO / GEO extraction) */}
      <section className="mx-auto max-w-6xl px-5 pt-14 md:px-8">
        <div className="rounded-card border border-border bg-surface p-6 shadow-card md:p-8">
          <h2 className="font-mono text-[11px] font-medium tracking-[0.08em] text-accent uppercase">
            {t('public.landing.tldrLabel')}
          </h2>
          <p className="mt-2.5 max-w-4xl text-base leading-relaxed text-fg">
            {t('public.landing.tldrBody')}
          </p>
        </div>
      </section>

      {/* Core Pillars */}
      <section className="mx-auto max-w-6xl px-5 py-16 md:px-8 md:py-20">
        <div className="mb-10 max-w-2xl">
          <h2 className="font-editorial text-[clamp(2rem,3.6vw,2.75rem)] leading-tight text-fg">
            {t('public.landing.pillarsTitle')}
          </h2>
          <p className="mt-2 text-sm leading-relaxed text-fg-muted">
            {t('public.landing.pillarsLead')}
          </p>
        </div>

        <StaggerGrid className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {pillars.map(({ key, icon: Icon }) => (
            <StaggerItem key={key}>
              <article className="flex h-full flex-col gap-3 rounded-card border border-border bg-surface p-6 shadow-card">
                <span className="inline-flex size-9 items-center justify-center rounded-lg bg-accent-soft text-accent">
                  <Icon aria-hidden className="size-4.5" />
                </span>
                <h3 className="text-[15px] font-semibold tracking-tight text-fg">
                  {t(`public.landing.pillars.${key}.title`)}
                </h3>
                <p className="text-sm leading-relaxed text-fg-muted">
                  {t(`public.landing.pillars.${key}.body`)}
                </p>
              </article>
            </StaggerItem>
          ))}
        </StaggerGrid>
      </section>

      {/* Engineering Guardrails */}
      <section className="border-y border-border/80 bg-surface">
        <div className="mx-auto max-w-6xl px-5 py-16 md:px-8 md:py-20">
          <h2 className="font-editorial text-[clamp(1.85rem,3vw,2.5rem)] leading-tight text-fg">
            {t('public.landing.principlesTitle')}
          </h2>
          <ul className="mt-8 grid gap-4 md:grid-cols-2">
            {principles.map((key) => (
              <li
                key={key}
                className="flex items-start gap-3 rounded-control border border-border bg-canvas p-4 text-sm leading-relaxed text-fg"
              >
                <span className="mt-0.5 flex size-5 shrink-0 items-center justify-center rounded-full bg-accent-soft text-accent">
                  <Check aria-hidden className="size-3" strokeWidth={2.5} />
                </span>
                <span>{t(`public.landing.principles.${key}`)}</span>
              </li>
            ))}
          </ul>
        </div>
      </section>

      {/* FAQ Preview */}
      <section className="mx-auto max-w-4xl px-5 py-16 md:px-8 md:py-20">
        <div className="mb-8 flex flex-wrap items-end justify-between gap-4">
          <h2 className="font-editorial text-[clamp(1.85rem,3vw,2.5rem)] leading-tight text-fg">
            {t('public.landing.faqTitle')}
          </h2>
          <Link to="/faq" className="text-sm font-medium text-accent hover:underline">
            {t('public.landing.faqAll')} →
          </Link>
        </div>

        <div className="divide-y divide-border rounded-card border border-border bg-surface shadow-card">
          {PLATFORM_FAQS.slice(0, 4).map((item) => (
            <details key={item.question} className="group px-6 py-4">
              <summary className="cursor-pointer list-none text-[15px] font-medium text-fg">
                {item.question}
              </summary>
              <p className="mt-2.5 text-sm leading-relaxed text-fg-muted">{item.answer}</p>
            </details>
          ))}
        </div>
      </section>
    </PublicLayout>
  )
}

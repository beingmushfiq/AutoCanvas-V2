import { useTranslation } from 'react-i18next'
import { LAST_UPDATED_ISO, PLATFORM_FAQS, buildFaqSchema } from '../../app/seo/seoConfig.ts'
import { usePageMeta } from '../../lib/hooks/usePageMeta.ts'
import { PublicLayout } from './PublicLayout.tsx'

export function FaqPage() {
  const { t } = useTranslation()

  usePageMeta({
    title: t('public.faq.title'),
    description: t('public.faq.description'),
    path: '/faq',
    index: true,
    jsonLd: buildFaqSchema(),
  })

  return (
    <PublicLayout>
      <article className="mx-auto max-w-4xl px-5 py-14 md:px-8 md:py-20">
        <header className="mb-10 border-b border-border pb-6">
          <span className="inline-flex items-center gap-2 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
            <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
            {t('public.faq.eyebrow')}
          </span>
          <h1 className="font-semibold tracking-[-0.025em] mt-3 text-[clamp(2.25rem,4.5vw,3.25rem)] leading-tight text-fg">
            {t('public.faq.title')}
          </h1>
          <p className="mt-3 max-w-2xl text-sm leading-relaxed text-fg-muted">
            {t('public.faq.description')}
          </p>
          <p className="mt-3 font-mono text-[11px] text-fg-muted">
            {t('public.footer.updated', { date: LAST_UPDATED_ISO })}
          </p>
        </header>

        <dl className="divide-y divide-border rounded-card border border-border bg-surface shadow-card">
          {PLATFORM_FAQS.map((item) => (
            <div key={item.question} className="px-6 py-5">
              <dt className="text-[16px] font-semibold tracking-tight text-fg">{item.question}</dt>
              <dd className="mt-2 text-sm leading-relaxed text-fg-muted">{item.answer}</dd>
            </div>
          ))}
        </dl>
      </article>
    </PublicLayout>
  )
}

export function PrivacyPage() {
  const { t } = useTranslation()

  usePageMeta({
    title: t('public.privacy.title'),
    description: t('public.privacy.description'),
    path: '/privacy',
    index: true,
  })

  const sections = ['isolation', 'credentials', 'conversions', 'deletion'] as const

  return (
    <PublicLayout>
      <article className="mx-auto max-w-3xl px-5 py-14 md:px-8 md:py-20">
        <header className="mb-10 border-b border-border pb-6">
          <span className="inline-flex items-center gap-2 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
            <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
            {t('public.privacy.eyebrow')}
          </span>
          <h1 className="font-semibold tracking-[-0.025em] mt-3 text-[clamp(2.25rem,4.5vw,3.25rem)] leading-tight text-fg">
            {t('public.privacy.title')}
          </h1>
          <p className="mt-3 text-sm leading-relaxed text-fg-muted">
            {t('public.privacy.description')}
          </p>
          <p className="mt-3 font-mono text-[11px] text-fg-muted">
            {t('public.footer.updated', { date: LAST_UPDATED_ISO })}
          </p>
        </header>

        <div className="flex flex-col gap-8">
          {sections.map((key) => (
            <section key={key}>
              <h2 className="text-lg font-semibold tracking-tight text-fg">
                {t(`public.privacy.sections.${key}.title`)}
              </h2>
              <p className="mt-2 text-sm leading-relaxed text-fg-muted">
                {t(`public.privacy.sections.${key}.body`)}
              </p>
            </section>
          ))}
        </div>
      </article>
    </PublicLayout>
  )
}

export function TermsPage() {
  const { t } = useTranslation()

  usePageMeta({
    title: t('public.terms.title'),
    description: t('public.terms.description'),
    path: '/terms',
    index: true,
  })

  const sections = ['billing', 'approvals', 'ai'] as const

  return (
    <PublicLayout>
      <article className="mx-auto max-w-3xl px-5 py-14 md:px-8 md:py-20">
        <header className="mb-10 border-b border-border pb-6">
          <span className="inline-flex items-center gap-2 font-mono text-[11px] font-medium tracking-[0.08em] text-fg-muted uppercase">
            <span aria-hidden className="size-1.5 rounded-full bg-accent-anchor" />
            {t('public.terms.eyebrow')}
          </span>
          <h1 className="font-semibold tracking-[-0.025em] mt-3 text-[clamp(2.25rem,4.5vw,3.25rem)] leading-tight text-fg">
            {t('public.terms.title')}
          </h1>
          <p className="mt-3 text-sm leading-relaxed text-fg-muted">
            {t('public.terms.description')}
          </p>
          <p className="mt-3 font-mono text-[11px] text-fg-muted">
            {t('public.footer.updated', { date: LAST_UPDATED_ISO })}
          </p>
        </header>

        <div className="flex flex-col gap-8">
          {sections.map((key) => (
            <section key={key}>
              <h2 className="text-lg font-semibold tracking-tight text-fg">
                {t(`public.terms.sections.${key}.title`)}
              </h2>
              <p className="mt-2 text-sm leading-relaxed text-fg-muted">
                {t(`public.terms.sections.${key}.body`)}
              </p>
            </section>
          ))}
        </div>
      </article>
    </PublicLayout>
  )
}

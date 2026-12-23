import { Check } from 'lucide-react'
import { motion, useReducedMotion } from 'motion/react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { usePublicPlans, type PublicPlan } from './publicPlans.ts'
import { formatMoney, formatNumber } from './format.ts'
import { SegmentedControl } from '../../../components/ui/SegmentedControl.tsx'
import { SectionHeading } from './Section.tsx'

type Currency = 'BDT' | 'USD'
type Period = 'month' | 'year'

const COUNTED = [
  'seats',
  'brands',
  'social_accounts',
  'posts_per_month',
  'monthly_ai_credits',
  'ad_accounts',
  'client_workspaces',
] as const
const SWITCHES = ['white_label', 'ad_ai_optimization'] as const
const RECOMMENDED = 'pro'

function PlanCard({
  plan,
  currency,
  period,
}: {
  plan: PublicPlan
  currency: Currency
  period: Period
}) {
  const { t, i18n } = useTranslation()
  const reduced = useReducedMotion()
  const lang = i18n.language
  const recommended = plan.key === RECOMMENDED
  const price = (currency === 'BDT' ? plan.prices_bdt : plan.prices)[period]
  const features: string[] = []
  for (const key of COUNTED) {
    const value = plan.entitlements[key]
    if (value === 0 || value === false || value === undefined) continue
    const shown =
      value === null
        ? t('public.landing.pricing.features.unlimited')
        : formatNumber(Number(value), lang)
    features.push(t(`public.landing.pricing.features.${key}`, { value: shown }))
  }
  for (const key of SWITCHES) {
    if (plan.entitlements[key] === true) features.push(t(`public.landing.pricing.features.${key}`))
  }
  const description = t(`public.landing.pricing.plans.${plan.key}` as never, {
    defaultValue: plan.description,
  }) as string

  const body = (
    <article
      aria-labelledby={`plan-${plan.key}`}
      className={`relative flex h-full flex-col gap-6 rounded-card p-6 transition-[transform,box-shadow] duration-300 hover:-translate-y-1 hover:shadow-float motion-reduce:hover:translate-y-0 ${
        recommended ? 'border-2 border-fg bg-surface' : 'border border-border bg-surface'
      }`}
    >
      <div className="flex items-center justify-between gap-3">
        <h3 id={`plan-${plan.key}`} className="text-[17px] font-semibold tracking-tight text-fg">
          {plan.name}
        </h3>
        {recommended ? (
          <span className="rounded-full bg-fg px-2.5 py-0.5 text-[11px] font-semibold text-canvas">
            {t('public.landing.pricing.recommended')}
          </span>
        ) : null}
      </div>
      <p className="-mt-3 min-h-10 text-[13px] leading-relaxed text-fg-muted">{description}</p>
      <p className="flex items-baseline gap-1.5">
        <span className="relative overflow-hidden text-[2.4rem] leading-none font-semibold tracking-[-0.03em] text-fg tabular">
          {/* The price rolls when the period or currency changes. */}
          <motion.span
            key={`${period}-${currency}`}
            className="inline-block"
            initial={reduced ? false : { y: '60%', opacity: 0 }}
            animate={{ y: 0, opacity: 1 }}
            transition={{ duration: 0.35, ease: [0.22, 1, 0.36, 1] }}
          >
            {formatMoney(price, currency, lang)}
          </motion.span>
        </span>
        <span className="text-[13px] text-fg-subtle">
          {t(
            period === 'month'
              ? 'public.landing.pricing.perMonth'
              : 'public.landing.pricing.perYear',
          )}
        </span>
      </p>
      <Link
        to="/sign-up"
        className={`inline-flex h-11 items-center justify-center rounded-control text-sm font-semibold transition ${
          recommended
            ? 'bg-ink-btn text-ink-btn-fg hover:opacity-90'
            : 'border border-border-strong bg-surface text-fg hover:bg-surface-muted'
        }`}
      >
        {price === 0
          ? t('public.landing.pricing.ctaFree')
          : t('public.landing.pricing.ctaPaid', { name: plan.name })}
      </Link>
      <ul className="flex flex-col gap-3 border-t border-border pt-5">
        {features.map((feature) => (
          <li
            key={feature}
            className="flex items-start gap-2.5 text-[13px] leading-snug text-fg-muted"
          >
            <Check aria-hidden className="mt-0.5 size-3.5 shrink-0 text-fg" strokeWidth={2.25} />
            {feature}
          </li>
        ))}
      </ul>
    </article>
  )

  return body
}

/** Pricing from the live plan catalogue, in taka or dollars, monthly or yearly. */
export function PricingSection() {
  const { t } = useTranslation()
  const [currency, setCurrency] = useState<Currency>('BDT')
  const [period, setPeriod] = useState<Period>('month')
  const { data, isPending, isError, refetch } = usePublicPlans()
  const placeholder = data?.plans.some((plan) => plan.placeholder)

  return (
    <section
      id="pricing"
      aria-labelledby="pricing-title"
      className="relative mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-24"
    >
      <SectionHeading
        id="pricing-title"
        center
        title={t('public.landing.pricing.title')}
        lead={t('public.landing.pricing.lead')}
      />

      <div className="mt-10 flex flex-wrap items-center justify-center gap-3">
        <SegmentedControl<Period>
          label={t('public.landing.pricing.period')}
          value={period}
          onChange={setPeriod}
          options={[
            { value: 'month', label: t('public.landing.pricing.monthly') },
            {
              value: 'year',
              label: `${t('public.landing.pricing.yearly')} · ${t('public.landing.pricing.yearlySave')}`,
            },
          ]}
        />
        <SegmentedControl<Currency>
          label={t('public.landing.pricing.currency')}
          value={currency}
          onChange={setCurrency}
          options={[
            { value: 'BDT', label: '৳ BDT' },
            { value: 'USD', label: '$ USD' },
          ]}
        />
      </div>

      <div className="mt-12" aria-live="polite" aria-busy={isPending}>
        {isPending ? (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            <span className="sr-only">{t('public.landing.pricing.loading')}</span>
            {[0, 1, 2, 3].map((i) => (
              <div
                key={i}
                aria-hidden
                className="h-[30rem] animate-pulse rounded-card border border-border bg-surface-muted"
              />
            ))}
          </div>
        ) : isError || !data ? (
          <div className="flex flex-col items-center gap-4 rounded-card border border-border bg-surface px-6 py-14 text-center">
            <p className="text-fg-muted">{t('public.landing.pricing.error')}</p>
            <button
              type="button"
              onClick={() => void refetch()}
              className="rounded-control border border-border-strong px-4 py-2 text-sm font-medium text-fg hover:bg-surface-muted"
            >
              {t('public.landing.pricing.retry')}
            </button>
          </div>
        ) : (
          <div className="grid items-stretch gap-4 md:grid-cols-2 lg:grid-cols-4">
            {data.plans.map((plan) => (
              <div key={plan.key} className="h-full">
                <PlanCard plan={plan} currency={currency} period={period} />
              </div>
            ))}
          </div>
        )}
      </div>

      {placeholder ? (
        <p className="mt-8 text-center text-xs text-fg-subtle">
          {t('public.landing.pricing.placeholder')}
        </p>
      ) : null}
    </section>
  )
}

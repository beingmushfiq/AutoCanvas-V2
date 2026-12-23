import { Check } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link } from 'react-router'
import { usePublicPlans, type PublicPlan } from './publicPlans.ts'
import { formatMoney, formatNumber } from './format.ts'
import { Reveal, SectionHeading } from './Section.tsx'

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

function Toggle<T extends string>({
  label,
  value,
  options,
  onChange,
}: {
  label: string
  value: T
  options: { value: T; label: string; note?: string }[]
  onChange: (value: T) => void
}) {
  return (
    <div
      role="group"
      aria-label={label}
      className="inline-flex rounded-full border border-white/10 bg-white/[0.04] p-1"
    >
      {options.map((option) => (
        <button
          key={option.value}
          type="button"
          aria-pressed={value === option.value}
          onClick={() => onChange(option.value)}
          className={`rounded-full px-4 py-1.5 text-sm font-medium transition-colors ${
            value === option.value ? 'bg-white text-[#05050c]' : 'text-white/60 hover:text-white'
          }`}
        >
          {option.label}
          {option.note ? (
            <span
              className={`ms-2 text-xs ${value === option.value ? 'text-emerald-700' : 'text-emerald-300/80'}`}
            >
              {option.note}
            </span>
          ) : null}
        </button>
      ))}
    </div>
  )
}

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
      className={`relative flex h-full flex-col gap-6 rounded-[1.35rem] p-7 ${
        recommended
          ? 'bg-[#0e0c26] shadow-[0_40px_100px_-30px_rgb(168_85_247/0.55)]'
          : 'border border-white/[0.08] bg-white/[0.03]'
      }`}
    >
      <div className="flex items-center justify-between gap-3">
        <h3 id={`plan-${plan.key}`} className="text-lg font-semibold tracking-tight text-white">
          {plan.name}
        </h3>
        {recommended ? (
          <span className="rounded-full bg-gradient-to-r from-indigo-400 to-fuchsia-400 px-2.5 py-0.5 text-[11px] font-semibold text-[#0b0a1a]">
            {t('public.landing.pricing.recommended')}
          </span>
        ) : null}
      </div>
      <p className="-mt-3 min-h-10 text-sm leading-relaxed text-white/50">{description}</p>
      <p className="flex items-baseline gap-1.5">
        <span className="text-[2.6rem] leading-none font-semibold tracking-[-0.04em] text-white">
          {formatMoney(price, currency, lang)}
        </span>
        <span className="text-sm text-white/45">
          {t(
            period === 'month'
              ? 'public.landing.pricing.perMonth'
              : 'public.landing.pricing.perYear',
          )}
        </span>
      </p>
      <Link
        to="/sign-up"
        className={`inline-flex h-11 items-center justify-center rounded-full text-sm font-semibold transition ${
          recommended
            ? 'bg-white text-[#05050c] hover:bg-white/90'
            : 'border border-white/15 bg-white/[0.04] text-white hover:bg-white/[0.09]'
        }`}
      >
        {price === 0
          ? t('public.landing.pricing.ctaFree')
          : t('public.landing.pricing.ctaPaid', { name: plan.name })}
      </Link>
      <ul className="flex flex-col gap-3 border-t border-white/[0.07] pt-6">
        {features.map((feature) => (
          <li key={feature} className="flex items-start gap-2.5 text-sm leading-snug text-white/70">
            <Check
              aria-hidden
              className="mt-0.5 size-4 shrink-0 text-indigo-300"
              strokeWidth={2.25}
            />
            {feature}
          </li>
        ))}
      </ul>
    </article>
  )

  return recommended ? (
    <div className="light-sweep relative h-full rounded-[1.45rem] p-[1.5px]">{body}</div>
  ) : (
    body
  )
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
        eyebrow={t('public.landing.pricing.eyebrow')}
        title={t('public.landing.pricing.title')}
        lead={t('public.landing.pricing.lead')}
      />

      <Reveal className="mt-10 flex flex-wrap items-center justify-center gap-3">
        <Toggle<Period>
          label={t('public.landing.pricing.period')}
          value={period}
          onChange={setPeriod}
          options={[
            { value: 'month', label: t('public.landing.pricing.monthly') },
            {
              value: 'year',
              label: t('public.landing.pricing.yearly'),
              note: t('public.landing.pricing.yearlySave'),
            },
          ]}
        />
        <Toggle<Currency>
          label={t('public.landing.pricing.currency')}
          value={currency}
          onChange={setCurrency}
          options={[
            { value: 'BDT', label: '৳ BDT' },
            { value: 'USD', label: '$ USD' },
          ]}
        />
      </Reveal>

      <div className="mt-12" aria-live="polite" aria-busy={isPending}>
        {isPending ? (
          <div className="grid gap-4 md:grid-cols-2 lg:grid-cols-4">
            <span className="sr-only">{t('public.landing.pricing.loading')}</span>
            {[0, 1, 2, 3].map((i) => (
              <div
                key={i}
                aria-hidden
                className="h-[34rem] animate-pulse rounded-[1.35rem] border border-white/[0.06] bg-white/[0.03]"
              />
            ))}
          </div>
        ) : isError || !data ? (
          <div className="flex flex-col items-center gap-4 rounded-[1.35rem] border border-white/[0.08] bg-white/[0.03] px-6 py-14 text-center">
            <p className="text-white/70">{t('public.landing.pricing.error')}</p>
            <button
              type="button"
              onClick={() => void refetch()}
              className="rounded-full border border-white/15 px-4 py-2 text-sm font-medium text-white hover:bg-white/[0.08]"
            >
              {t('public.landing.pricing.retry')}
            </button>
          </div>
        ) : (
          <div className="grid items-stretch gap-4 md:grid-cols-2 lg:grid-cols-4">
            {data.plans.map((plan, i) => (
              <Reveal key={plan.key} delay={i * 0.07} className="h-full">
                <PlanCard plan={plan} currency={currency} period={period} />
              </Reveal>
            ))}
          </div>
        )}
      </div>

      {placeholder ? (
        <p className="mt-8 text-center text-xs text-white/40">
          {t('public.landing.pricing.placeholder')}
        </p>
      ) : null}
    </section>
  )
}

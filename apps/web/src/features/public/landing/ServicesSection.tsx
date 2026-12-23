import {
  Clapperboard,
  Globe,
  Megaphone,
  MessagesSquare,
  Sparkles,
  Star,
  UserRound,
  type LucideIcon,
} from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { formatMoney } from './format.ts'
import { NetBadge, SampleChip } from './marks.tsx'
import { SectionHeading } from './Section.tsx'

function ServiceCard({
  service,
  icon: Icon,
  className = '',
  children,
}: {
  service: string
  icon: LucideIcon
  className?: string
  children?: ReactNode
}) {
  const { t } = useTranslation()
  return (
    <article
      className={`group flex flex-col gap-5 rounded-card border border-border bg-surface p-6 transition-[transform,box-shadow,border-color] duration-300 hover:-translate-y-1 hover:border-border-strong hover:shadow-float motion-reduce:hover:translate-y-0 ${className}`}
    >
      <span className="inline-flex size-9 items-center justify-center rounded-control border border-border bg-canvas text-fg-muted transition-colors duration-300 group-hover:border-accent/40 group-hover:bg-accent-soft group-hover:text-accent">
        <Icon aria-hidden className="size-[18px]" />
      </span>
      <div className="flex flex-col gap-1.5">
        <h3 className="text-[17px] leading-snug font-semibold tracking-[-0.01em] text-fg">
          {t(`public.landing.services.${service}.title` as never)}
        </h3>
        <p className="max-w-md text-[14px] leading-relaxed text-fg-muted">
          {t(`public.landing.services.${service}.body` as never)}
        </p>
      </div>
      {children ? <div className="mt-auto">{children}</div> : null}
    </article>
  )
}

/** Illustration: spend by network against a daily cap in taka. Sample data. */
function AdsVisual() {
  const { t, i18n } = useTranslation()
  const bars = [
    { net: 'FB', value: 0.72 },
    { net: 'IG', value: 0.54 },
    { net: 'TT', value: 0.38 },
    { net: 'in', value: 0.2 },
  ]
  return (
    <div aria-hidden className="rounded-control border border-border bg-canvas p-4">
      <div className="flex items-center justify-between">
        <span className="text-xs text-fg-subtle">
          {t('public.landing.services.mock.cap')} · {formatMoney(500000, 'BDT', i18n.language)}
        </span>
        <SampleChip />
      </div>
      <div className="mt-3 flex flex-col gap-2">
        {bars.map((bar) => (
          <div key={bar.net} className="flex items-center gap-3">
            <NetBadge network={bar.net} />
            <div className="h-1.5 flex-1 overflow-hidden rounded-full bg-surface-muted">
              <div
                className="h-full rounded-full bg-fg-muted"
                style={{ width: `${bar.value * 100}%` }}
              />
            </div>
          </div>
        ))}
      </div>
      <p className="mt-3 text-[13px] text-fg-muted">
        <span className="font-semibold text-fg tabular">
          {formatMoney(312000, 'BDT', i18n.language)}
        </span>{' '}
        {t('public.landing.services.mock.spent')}
      </p>
    </div>
  )
}

/** Illustration: a WhatsApp message with an AI-suggested reply waiting for approval. Sample data. */
function InboxVisual() {
  const { t } = useTranslation()
  return (
    <div aria-hidden className="flex flex-col gap-2.5">
      <div className="flex items-start gap-2">
        <NetBadge network="WA" />
        <p className="rounded-control border border-border bg-canvas px-3 py-2 text-[13px] leading-snug text-fg">
          {t('public.landing.services.mock.inboxMessage')}
        </p>
      </div>
      <p className="ms-6 inline-flex items-center gap-1.5 self-start rounded-full border border-border px-2.5 py-1 text-xs text-fg-muted">
        <Sparkles className="size-3.5" />
        {t('public.landing.services.mock.inboxSuggest')}
      </p>
    </div>
  )
}

/** Illustration: one contact's activity across channels. Sample data. */
function CrmVisual() {
  const { t } = useTranslation()
  const events = [
    { net: 'FB', text: 't1', ago: 'ago1' },
    { net: 'WA', text: 't2', ago: 'ago2' },
    { net: 'Web', text: 't3', ago: 'ago3' },
  ] as const
  return (
    <div
      aria-hidden
      className="flex flex-col gap-3 rounded-control border border-border bg-canvas p-4 md:flex-row md:items-center md:gap-6"
    >
      <div className="flex items-center gap-3 md:w-48 md:shrink-0">
        <span className="inline-flex size-9 items-center justify-center rounded-full border border-border bg-surface text-xs font-semibold text-fg-muted">
          NJ
        </span>
        <span className="flex flex-col gap-0.5">
          <span className="text-[13px] font-semibold text-fg">
            {t('public.landing.services.mock.contact')}
          </span>
          <SampleChip />
        </span>
      </div>
      <ol className="grid flex-1 gap-2 md:grid-cols-3">
        {events.map((event) => (
          <li
            key={event.text}
            className="flex items-center gap-2 rounded-control border border-border bg-surface px-2.5 py-2"
          >
            <NetBadge network={event.net} />
            <span className="flex-1 text-[12.5px] leading-snug text-fg">
              {t(`public.landing.services.mock.${event.text}`)}
            </span>
            <span className="text-[10px] text-fg-subtle">
              {t(`public.landing.services.mock.${event.ago}`)}
            </span>
          </li>
        ))}
      </ol>
    </div>
  )
}

/** Growth services: the six services, the widest three with a small illustration. */
export function ServicesSection() {
  const { t } = useTranslation()
  return (
    <section
      aria-labelledby="services-title"
      className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28"
    >
      <SectionHeading
        id="services-title"
        title={t('public.landing.services.title')}
        lead={t('public.landing.services.lead')}
      />
      <div className="mt-12 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <ServiceCard service="ads" icon={Megaphone} className="md:col-span-2">
          <AdsVisual />
        </ServiceCard>
        <ServiceCard service="inbox" icon={MessagesSquare}>
          <InboxVisual />
        </ServiceCard>
        <ServiceCard service="websites" icon={Globe} />
        <ServiceCard service="reviews" icon={Star} />
        <ServiceCard service="ugc" icon={Clapperboard} />
        <ServiceCard service="crm" icon={UserRound} className="md:col-span-2 lg:col-span-3">
          <CrmVisual />
        </ServiceCard>
      </div>
    </section>
  )
}

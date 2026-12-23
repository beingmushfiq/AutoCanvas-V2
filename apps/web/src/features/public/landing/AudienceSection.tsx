import {
  BadgeCheck,
  Building2,
  Check,
  Lock,
  ShieldBan,
  Sparkles,
  Store,
  Wallet,
} from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { formatNumber } from './format.ts'
import { SectionHeading } from './Section.tsx'

/** Illustration: an agency's client workspaces, each with its own approval queue. Sample data. */
function AgencyVisual() {
  const { t, i18n } = useTranslation()
  const clients = [
    { key: 'c1', initials: 'DR', pending: 3 },
    { key: 'c2', initials: 'PT', pending: 0 },
    { key: 'c3', initials: 'ST', pending: 1 },
  ] as const
  return (
    <ul
      aria-hidden
      className="divide-y divide-border rounded-control border border-border bg-canvas"
    >
      {clients.map((client) => (
        <li key={client.key} className="flex items-center gap-3 px-3 py-2.5">
          <span className="inline-flex size-7 items-center justify-center rounded-control border border-border bg-surface text-[10px] font-semibold text-fg-muted">
            {client.initials}
          </span>
          <span className="flex-1 text-[13px] font-medium text-fg">
            {t(`public.landing.audiences.mock.${client.key}`)}
          </span>
          <span className={`text-xs ${client.pending ? 'text-warning' : 'text-success'}`}>
            {client.pending
              ? t('public.landing.audiences.mock.toApprove', {
                  value: formatNumber(client.pending, i18n.language),
                })
              : t('public.landing.audiences.mock.live')}
          </span>
        </li>
      ))}
    </ul>
  )
}

/** Illustration: a Bangla post written with AI, paid for with bKash or Nagad. Sample data. */
function BusinessVisual() {
  const { t } = useTranslation()
  return (
    <div aria-hidden className="flex flex-col gap-2.5">
      <div className="rounded-control border border-border bg-canvas p-3.5">
        <p className="flex items-center gap-1.5 text-xs text-fg-subtle">
          <Sparkles className="size-3" />
          {t('public.landing.audiences.mock.aiWrote')}
        </p>
        <p lang="bn" className="mt-1.5 text-[15px] leading-relaxed text-fg">
          {t('public.landing.audiences.mock.sample')}
        </p>
      </div>
      <div className="flex gap-2">
        <span className="rounded-control border border-border px-2.5 py-1 text-xs font-medium text-fg-muted">
          bKash
        </span>
        <span className="rounded-control border border-border px-2.5 py-1 text-xs font-medium text-fg-muted">
          Nagad
        </span>
      </div>
    </div>
  )
}

const AUDIENCES = [
  { key: 'agency', icon: Building2, Visual: AgencyVisual },
  { key: 'business', icon: Store, Visual: BusinessVisual },
] as const

const RULES = [
  { key: 'money', icon: Wallet },
  { key: 'ai', icon: ShieldBan },
  { key: 'honest', icon: BadgeCheck },
  { key: 'data', icon: Lock },
] as const

/** Who AutoCanvas is for (agencies, businesses), then the rules the product never bends. */
export function AudienceSection() {
  const { t } = useTranslation()
  const k = (key: string) => t(`public.landing.${key}` as never) as string
  return (
    <section
      aria-labelledby="audiences-title"
      className="mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-28"
    >
      <SectionHeading id="audiences-title" title={k('audiences.title')} />

      <div className="mt-12 grid gap-4 md:grid-cols-2">
        {AUDIENCES.map(({ key, icon: Icon, Visual }) => (
          <article
            key={key}
            className="flex flex-col gap-5 rounded-card border border-border bg-surface p-6 md:p-7"
          >
            <span className="inline-flex items-center gap-1.5 self-start text-[13px] font-medium text-fg-muted">
              <Icon aria-hidden className="size-4" />
              {k(`audiences.${key}.label`)}
            </span>
            <h3 className="text-[clamp(1.35rem,2.2vw,1.7rem)] leading-tight font-semibold tracking-[-0.02em] text-fg">
              {k(`audiences.${key}.title`)}
            </h3>
            <Visual />
            <ul className="flex flex-col gap-2.5">
              {(['p1', 'p2', 'p3'] as const).map((point) => (
                <li
                  key={point}
                  className="flex items-start gap-2.5 text-[14px] leading-relaxed text-fg-muted"
                >
                  <Check aria-hidden className="mt-1 size-3.5 shrink-0 text-fg" strokeWidth={2.5} />
                  {k(`audiences.${key}.${point}`)}
                </li>
              ))}
            </ul>
          </article>
        ))}
      </div>

      <h3 className="mt-20 text-[clamp(1.25rem,2vw,1.5rem)] font-semibold tracking-[-0.02em] text-fg">
        {k('trust.title')}
      </h3>
      <ul className="mt-6 grid gap-px overflow-hidden rounded-card border border-border bg-border sm:grid-cols-2 lg:grid-cols-4">
        {RULES.map(({ key, icon: Icon }) => (
          <li key={key} className="flex flex-col gap-2.5 bg-surface p-6">
            <Icon aria-hidden className="size-[18px] text-fg-muted" />
            <h4 className="text-[15px] font-semibold text-fg">{k(`trust.${key}.title`)}</h4>
            <p className="text-[13px] leading-relaxed text-fg-muted">{k(`trust.${key}.body`)}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

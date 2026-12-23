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
import { Reveal, SectionHeading, SpotlightCard } from './Section.tsx'

const AUDIENCES = [
  { key: 'agency', icon: Building2, glow: 'from-indigo-500/25', Visual: AgencyVisual },
  { key: 'business', icon: Store, glow: 'from-amber-500/20', Visual: BusinessVisual },
] as const

const RULES = [
  { key: 'money', icon: Wallet },
  { key: 'ai', icon: ShieldBan },
  { key: 'honest', icon: BadgeCheck },
  { key: 'data', icon: Lock },
] as const

/** Illustration: an agency's client workspaces, each with its own approval queue. Sample data. */
function AgencyVisual() {
  const { t, i18n } = useTranslation()
  const clients = [
    { key: 'c1', initials: 'DR', tone: 'from-amber-400 to-orange-500', pending: 3 },
    { key: 'c2', initials: 'PT', tone: 'from-sky-400 to-indigo-500', pending: 0 },
    { key: 'c3', initials: 'ST', tone: 'from-emerald-400 to-teal-500', pending: 1 },
  ] as const
  return (
    <div aria-hidden className="flex flex-col gap-2">
      {clients.map((client) => (
        <div
          key={client.key}
          className="flex items-center gap-3 rounded-xl border border-white/[0.07] bg-[#0b0a1a]/70 px-3.5 py-2.5"
        >
          <span
            className={`inline-flex size-7 items-center justify-center rounded-lg bg-gradient-to-br text-[10px] font-semibold text-white ${client.tone}`}
          >
            {client.initials}
          </span>
          <span className="flex-1 text-[13px] font-medium text-white/85">
            {t(`public.landing.audiences.mock.${client.key}`)}
          </span>
          <span
            className={`rounded-full px-2 py-0.5 text-[11px] font-medium ${
              client.pending
                ? 'bg-amber-400/15 text-amber-200'
                : 'bg-emerald-400/15 text-emerald-200'
            }`}
          >
            {client.pending
              ? t('public.landing.audiences.mock.toApprove', {
                  value: formatNumber(client.pending, i18n.language),
                })
              : t('public.landing.audiences.mock.live')}
          </span>
        </div>
      ))}
    </div>
  )
}

/** Illustration: a Bangla post written with AI, paid for with bKash or Nagad. Sample data. */
function BusinessVisual() {
  const { t } = useTranslation()
  return (
    <div aria-hidden className="flex flex-col gap-3">
      <div className="rounded-xl border border-white/[0.07] bg-[#0b0a1a]/70 p-4">
        <p className="flex items-center gap-1.5 font-mono text-[10px] tracking-wide text-fuchsia-200/80 uppercase">
          <Sparkles className="size-3" />
          {t('public.landing.audiences.mock.aiWrote')}
        </p>
        <p lang="bn" className="mt-2 text-[15px] leading-relaxed text-white/90">
          {t('public.landing.audiences.mock.sample')}
        </p>
      </div>
      <div className="flex gap-2">
        <span className="rounded-lg bg-[#e2136e] px-3 py-1.5 text-[12px] font-semibold text-white">
          bKash
        </span>
        <span className="rounded-lg bg-[#f6921e] px-3 py-1.5 text-[12px] font-semibold text-white">
          Nagad
        </span>
      </div>
    </div>
  )
}

/** Who AutoCanvas is for (agencies, businesses), then the rules the product never bends. */
export function AudienceSection() {
  const { t } = useTranslation()
  const k = (key: string) => t(`public.landing.${key}` as never) as string
  return (
    <section
      aria-labelledby="audiences-title"
      className="relative mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-24"
    >
      <SectionHeading
        id="audiences-title"
        eyebrow={k('audiences.eyebrow')}
        title={k('audiences.title')}
      />

      <div className="mt-14 grid gap-4 md:grid-cols-2">
        {AUDIENCES.map(({ key, icon: Icon, glow, Visual }, i) => (
          <Reveal key={key} delay={i * 0.1}>
            <SpotlightCard className="h-full p-7 md:p-9">
              <span
                aria-hidden
                className={`pointer-events-none absolute -top-24 -left-10 h-56 w-72 rounded-full bg-gradient-to-b ${glow} to-transparent blur-3xl`}
              />
              <div className="relative flex flex-col gap-6">
                <span className="inline-flex items-center gap-2 self-start rounded-full border border-white/10 bg-white/[0.05] px-3 py-1 text-xs font-medium text-white/75">
                  <Icon aria-hidden className="size-3.5" />
                  {k(`audiences.${key}.label`)}
                </span>
                <h3 className="text-[clamp(1.6rem,2.6vw,2.1rem)] leading-tight font-semibold tracking-[-0.035em] text-white">
                  {k(`audiences.${key}.title`)}
                </h3>
                <Visual />
                <ul className="flex flex-col gap-3.5">
                  {(['p1', 'p2', 'p3'] as const).map((point) => (
                    <li
                      key={point}
                      className="flex items-start gap-3 text-[0.98rem] leading-relaxed text-white/70"
                    >
                      <span className="mt-1 inline-flex size-5 shrink-0 items-center justify-center rounded-full bg-white/[0.08] text-white">
                        <Check aria-hidden className="size-3" strokeWidth={2.5} />
                      </span>
                      {k(`audiences.${key}.${point}`)}
                    </li>
                  ))}
                </ul>
              </div>
            </SpotlightCard>
          </Reveal>
        ))}
      </div>

      <Reveal className="mt-24">
        <h3 className="text-[clamp(1.4rem,2.2vw,1.8rem)] font-semibold tracking-[-0.03em] text-white">
          {k('trust.title')}
        </h3>
      </Reveal>
      <ul className="mt-8 grid gap-px overflow-hidden rounded-[1.4rem] border border-white/[0.08] bg-white/[0.08] sm:grid-cols-2 lg:grid-cols-4">
        {RULES.map(({ key, icon: Icon }) => (
          <li key={key} className="flex flex-col gap-3 bg-[#05050c] p-7">
            <Icon aria-hidden className="size-5 text-indigo-300" />
            <h4 className="text-base font-semibold tracking-tight text-white">
              {k(`trust.${key}.title`)}
            </h4>
            <p className="text-sm leading-relaxed text-white/50">{k(`trust.${key}.body`)}</p>
          </li>
        ))}
      </ul>
    </section>
  )
}

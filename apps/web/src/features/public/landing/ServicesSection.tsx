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
import { motion } from 'motion/react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { EASE } from './motion.ts'
import { NetBadge, SampleChip } from './panels.tsx'
import { formatMoney } from './format.ts'
import { Reveal, SectionHeading, SpotlightCard } from './Section.tsx'

const TONES = {
  indigo: 'from-indigo-500/30 to-indigo-500/5 text-indigo-200 ring-indigo-400/30',
  fuchsia: 'from-fuchsia-500/30 to-fuchsia-500/5 text-fuchsia-200 ring-fuchsia-400/30',
  emerald: 'from-emerald-500/30 to-emerald-500/5 text-emerald-200 ring-emerald-400/30',
  amber: 'from-amber-500/30 to-amber-500/5 text-amber-200 ring-amber-400/30',
  sky: 'from-sky-500/30 to-sky-500/5 text-sky-200 ring-sky-400/30',
  rose: 'from-rose-500/30 to-rose-500/5 text-rose-200 ring-rose-400/30',
} as const

function ServiceCard({
  service,
  icon: Icon,
  tone,
  className = '',
  delay = 0,
  children,
}: {
  service: string
  icon: LucideIcon
  tone: keyof typeof TONES
  className?: string
  delay?: number
  children?: ReactNode
}) {
  const { t } = useTranslation()
  return (
    <Reveal className={className} delay={delay}>
      <SpotlightCard className="flex h-full flex-col gap-6 p-7 md:p-8">
        <span
          className={`inline-flex size-11 items-center justify-center rounded-xl bg-gradient-to-b ring-1 ${TONES[tone]}`}
        >
          <Icon aria-hidden className="size-5" />
        </span>
        <div className="flex flex-col gap-2.5">
          <h3 className="text-[1.3rem] leading-snug font-semibold tracking-[-0.02em] text-white">
            {t(`public.landing.services.${service}.title` as never)}
          </h3>
          <p className="max-w-md text-[0.95rem] leading-relaxed text-white/55">
            {t(`public.landing.services.${service}.body` as never)}
          </p>
        </div>
        {children ? <div className="mt-auto">{children}</div> : null}
      </SpotlightCard>
    </Reveal>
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
    <div
      aria-hidden
      className="rounded-2xl border border-white/[0.08] bg-[#0b0a1a]/80 p-5 shadow-[inset_0_1px_0_rgb(255_255_255/0.05)]"
    >
      <div className="flex items-center justify-between">
        <span className="font-mono text-[10px] tracking-wide text-white/45 uppercase">
          {t('public.landing.services.mock.cap')} · {formatMoney(500000, 'BDT', i18n.language)}
        </span>
        <SampleChip />
      </div>
      <div className="mt-4 flex flex-col gap-2.5">
        {bars.map((bar, i) => (
          <div key={bar.net} className="flex items-center gap-3">
            <NetBadge network={bar.net} />
            <div className="h-2 flex-1 overflow-hidden rounded-full bg-white/[0.06]">
              <motion.div
                className="h-full rounded-full bg-gradient-to-r from-indigo-400 via-fuchsia-400 to-amber-300"
                initial={{ width: 0 }}
                whileInView={{ width: `${bar.value * 100}%` }}
                viewport={{ once: true }}
                transition={{ duration: 1.1, delay: 0.15 * i, ease: EASE }}
              />
            </div>
          </div>
        ))}
      </div>
      <p className="mt-4 text-sm text-white/70">
        <span className="font-semibold text-white">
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
    <div aria-hidden className="flex flex-col gap-3">
      <div className="flex items-start gap-2.5">
        <NetBadge network="WA" />
        <p className="rounded-2xl rounded-tl-sm border border-white/[0.07] bg-white/[0.05] px-3.5 py-2.5 text-[13px] leading-snug text-white/80">
          {t('public.landing.panels.inboxMessage')}
        </p>
      </div>
      <motion.div
        className="ms-7 flex items-center gap-2 self-start rounded-full border border-emerald-400/25 bg-emerald-400/10 px-3 py-1.5 text-[12px] font-medium text-emerald-200"
        initial={{ opacity: 0, y: 8 }}
        whileInView={{ opacity: 1, y: 0 }}
        viewport={{ once: true }}
        transition={{ duration: 0.6, delay: 0.5, ease: EASE }}
      >
        <Sparkles className="size-3.5" />
        {t('public.landing.panels.inboxSuggest')}
      </motion.div>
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
      className="flex flex-col gap-4 rounded-2xl border border-white/[0.08] bg-[#0b0a1a]/80 p-5 md:flex-row md:items-center md:gap-8"
    >
      <div className="flex items-center gap-3 md:w-52 md:shrink-0">
        <span className="inline-flex size-11 items-center justify-center rounded-full bg-gradient-to-br from-rose-400 to-amber-300 text-sm font-semibold text-[#1a0f0a]">
          NJ
        </span>
        <div className="flex flex-col">
          <span className="text-sm font-semibold text-white">
            {t('public.landing.services.mock.contact')}
          </span>
          <SampleChip />
        </div>
      </div>
      <ol className="grid flex-1 gap-2.5 md:grid-cols-3">
        {events.map((event, i) => (
          <motion.li
            key={event.text}
            className="flex items-center gap-2.5 rounded-xl border border-white/[0.07] bg-white/[0.03] px-3 py-2.5"
            initial={{ opacity: 0, x: -12 }}
            whileInView={{ opacity: 1, x: 0 }}
            viewport={{ once: true }}
            transition={{ duration: 0.6, delay: 0.2 + 0.15 * i, ease: EASE }}
          >
            <NetBadge network={event.net} />
            <span className="flex-1 text-[12.5px] leading-snug text-white/75">
              {t(`public.landing.services.mock.${event.text}`)}
            </span>
            <span className="font-mono text-[10px] text-white/35">
              {t(`public.landing.services.mock.${event.ago}`)}
            </span>
          </motion.li>
        ))}
      </ol>
    </div>
  )
}

/** Growth services: a bento of the six services, the two widest with a small live illustration. */
export function ServicesSection() {
  const { t } = useTranslation()
  return (
    <section
      aria-labelledby="services-title"
      className="relative mx-auto max-w-6xl px-5 py-20 md:px-8 md:py-24"
    >
      <SectionHeading
        id="services-title"
        eyebrow={t('public.landing.services.eyebrow')}
        title={t('public.landing.services.title')}
        lead={t('public.landing.services.lead')}
      />
      <div className="mt-14 grid gap-4 md:grid-cols-2 lg:grid-cols-3">
        <ServiceCard service="ads" icon={Megaphone} tone="fuchsia" className="md:col-span-2">
          <AdsVisual />
        </ServiceCard>
        <ServiceCard service="inbox" icon={MessagesSquare} tone="emerald" delay={0.08}>
          <InboxVisual />
        </ServiceCard>
        <ServiceCard service="websites" icon={Globe} tone="sky" />
        <ServiceCard service="reviews" icon={Star} tone="amber" delay={0.08} />
        <ServiceCard service="ugc" icon={Clapperboard} tone="rose" delay={0.16} />
        <ServiceCard
          service="crm"
          icon={UserRound}
          tone="indigo"
          className="md:col-span-2 lg:col-span-3"
        >
          <CrmVisual />
        </ServiceCard>
      </div>
    </section>
  )
}

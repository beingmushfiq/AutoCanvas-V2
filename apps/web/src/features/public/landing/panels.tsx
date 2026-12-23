import { Check, MessageCircle, Sparkles, TrendingUp } from 'lucide-react'
import { motion } from 'motion/react'
import { useEffect, useId, useState, type ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { EASE, useWeekdays } from './motion.ts'

/**
 * Decorative glass product panels for the 3D landing scenes (hero cluster and stack). All of it is
 * illustration with labelled sample data; callers hide it from assistive technology.
 */

export function Glass({ children, className = '' }: { children: ReactNode; className?: string }) {
  return (
    <div
      className={`relative overflow-hidden rounded-2xl border border-white/10 bg-[#0d0d1c]/80 shadow-[0_40px_90px_-24px_rgb(0_0_0/0.85),inset_0_1px_0_rgb(255_255_255/0.08)] backdrop-blur-xl ${className}`}
    >
      {/* soft top sheen */}
      <span className="pointer-events-none absolute inset-x-0 top-0 h-px bg-gradient-to-r from-transparent via-white/25 to-transparent" />
      {children}
    </div>
  )
}

const NETWORK_TONE: Record<string, string> = {
  IG: 'bg-gradient-to-br from-fuchsia-500 to-orange-400 text-white',
  FB: 'bg-blue-600 text-white',
  in: 'bg-sky-700 text-white',
  TT: 'bg-white text-black',
  WA: 'bg-emerald-500 text-white',
  Web: 'bg-sky-500 text-white',
}

export function NetBadge({ network }: { network: string }) {
  return (
    <span
      className={`inline-flex h-4 min-w-4 items-center justify-center rounded-[5px] px-1 font-mono text-[9px] font-semibold ${NETWORK_TONE[network] ?? 'bg-white/20 text-white'}`}
    >
      {network}
    </span>
  )
}

export function Avatar({ initials, tone }: { initials: string; tone: string }) {
  return (
    <span
      className={`inline-flex size-6 items-center justify-center rounded-full text-[9.5px] font-semibold text-white ring-2 ring-[#0d0d1c] ${tone}`}
    >
      {initials}
    </span>
  )
}

export function SampleChip() {
  const { t } = useTranslation()
  return (
    <span className="rounded-full border border-white/10 bg-white/[0.06] px-2 py-0.5 font-mono text-[9px] tracking-wide text-white/55 uppercase">
      {t('public.landing.panels.sample')}
    </span>
  )
}

/** A rising area chart drawn in SVG; `draw` animates the line in. */
export function Sparkline({ draw = true, className = '' }: { draw?: boolean; className?: string }) {
  const line = 'M0 46 L18 40 L36 42 L54 30 L72 33 L90 20 L108 24 L126 12 L144 8'
  const id = useId() // unique gradient ids: several sparklines can be on the page at once
  return (
    <svg viewBox="0 0 144 52" className={className} preserveAspectRatio="none">
      <defs>
        <linearGradient id={`${id}-fill`} x1="0" x2="0" y1="0" y2="1">
          <stop offset="0%" stopColor="#a78bfa" stopOpacity="0.45" />
          <stop offset="100%" stopColor="#a78bfa" stopOpacity="0" />
        </linearGradient>
        <linearGradient id={`${id}-line`} x1="0" x2="1" y1="0" y2="0">
          <stop offset="0%" stopColor="#818cf8" />
          <stop offset="60%" stopColor="#e879f9" />
          <stop offset="100%" stopColor="#fbbf24" />
        </linearGradient>
      </defs>
      <path d={`${line} L144 52 L0 52 Z`} fill={`url(#${id}-fill)`} />
      <motion.path
        d={line}
        fill="none"
        stroke={`url(#${id}-line)`}
        strokeWidth="2.5"
        strokeLinecap="round"
        initial={false}
        animate={{ pathLength: draw ? 1 : 0 }}
        transition={{ duration: 1.4, ease: EASE }}
      />
    </svg>
  )
}

/** Types text out like a live AI draft; whole when `instant`. Remount (key) on new text. */
export function Typewriter({ text, instant }: { text: string; instant: boolean }) {
  const [count, setCount] = useState(0)
  useEffect(() => {
    if (instant) return
    const timer = window.setInterval(() => setCount((c) => Math.min(text.length, c + 2)), 22)
    return () => window.clearInterval(timer)
  }, [text, instant])
  const shown = instant ? text.length : count
  return (
    <p className="text-[12px] leading-relaxed text-white/85">
      {text.slice(0, shown)}
      {shown < text.length && (
        <span className="ms-px inline-block h-3 w-[2px] translate-y-0.5 animate-pulse bg-fuchsia-400" />
      )}
    </p>
  )
}

type PostKey = 'p1' | 'p2' | 'p3' | 'p4' | 'p5' | 'p6'
const WEEK: { key: PostKey; day: number; network: string }[] = [
  { key: 'p1', day: 0, network: 'IG' },
  { key: 'p6', day: 0, network: 'FB' },
  { key: 'p2', day: 1, network: 'FB' },
  { key: 'p3', day: 2, network: 'in' },
  { key: 'p4', day: 3, network: 'IG' },
  { key: 'p5', day: 4, network: 'TT' },
]

/** Main dashboard: week calendar. `live` marks published posts; `focus` rings the AI-drafted post. */
export function DashboardPanel({
  live = false,
  focus = false,
}: {
  live?: boolean
  focus?: boolean
}) {
  const { t } = useTranslation()
  const days = useWeekdays(5)
  return (
    <Glass className="w-[560px]">
      <div className="flex h-9 items-center gap-1.5 border-b border-white/[0.07] px-3.5">
        <span className="size-2 rounded-full bg-white/15" />
        <span className="size-2 rounded-full bg-white/15" />
        <span className="size-2 rounded-full bg-white/15" />
        <span className="ms-3 font-mono text-[10.5px] text-white/50">
          {t('public.landing.panels.dashboard')}
        </span>
        <span className="ms-auto">
          <SampleChip />
        </span>
      </div>
      <div className="grid grid-cols-5 gap-px bg-white/[0.06] p-px">
        {days.map((day, d) => (
          <div key={day} className="flex min-h-[170px] flex-col gap-1.5 bg-[#0b0b18] p-2">
            <span className="font-mono text-[9.5px] tracking-wider text-white/40 uppercase">
              {day}
            </span>
            {WEEK.filter((p) => p.day === d).map((p) => (
              <div
                key={p.key}
                className={`rounded-lg border bg-white/[0.04] p-1.5 ${
                  focus && p.key === 'p5'
                    ? 'border-fuchsia-400/70 shadow-[0_0_18px_-2px] shadow-fuchsia-500/60'
                    : 'border-white/[0.08]'
                }`}
              >
                <NetBadge network={p.network} />
                <p className="mt-1 text-[10.5px] leading-snug font-medium text-white/85">
                  {t(`public.landing.scene.mock.posts.${p.key}`)}
                </p>
                {live && (
                  <span
                    className={`mt-1 flex items-center gap-1 text-[9px] font-medium ${p.key === 'p6' ? 'text-white/45' : 'text-emerald-400'}`}
                  >
                    <span
                      className={`size-1.5 rounded-full ${p.key === 'p6' ? 'bg-white/30' : 'bg-emerald-400'}`}
                    />
                    {p.key === 'p6'
                      ? t('public.landing.scene.mock.scheduled')
                      : t('public.landing.scene.mock.live')}
                  </span>
                )}
              </div>
            ))}
          </div>
        ))}
      </div>
    </Glass>
  )
}

export function AiDraftPanel({
  typing = false,
  instant = true,
}: {
  typing?: boolean
  instant?: boolean
}) {
  const { t, i18n } = useTranslation()
  const text = t('public.landing.scene.mock.draftText')
  return (
    <Glass className="w-[270px] p-3.5">
      <div className="flex items-center gap-1.5 font-mono text-[9.5px] tracking-wider text-fuchsia-300 uppercase">
        <Sparkles className="size-3" />
        {t('public.landing.scene.mock.draftLabel')}
      </div>
      <div className="mt-2 min-h-[4.6em]">
        {typing ? (
          <Typewriter key={i18n.language} text={text} instant={instant} />
        ) : (
          <p className="text-[12px] leading-relaxed text-white/85">{text}</p>
        )}
      </div>
      <div className="mt-2 flex items-center gap-1.5 text-[10px] text-emerald-400">
        <Check className="size-3" strokeWidth={3} />
        {t('public.landing.scene.mock.checks')}
      </div>
    </Glass>
  )
}

export function ReachPanel({ draw = true }: { draw?: boolean }) {
  const { t } = useTranslation()
  return (
    <Glass className="w-[230px] p-3.5">
      <div className="flex items-center justify-between">
        <span className="text-[10.5px] text-white/55">{t('public.landing.panels.reach')}</span>
        <TrendingUp className="size-3.5 text-emerald-400" />
      </div>
      <div className="mt-1 flex items-baseline gap-2">
        <span className="text-[22px] font-semibold tracking-tight text-white">
          {t('public.landing.panels.reachValue')}
        </span>
        <span className="text-[11px] font-medium text-emerald-400">
          {t('public.landing.panels.reachDelta')}
        </span>
      </div>
      <Sparkline draw={draw} className="mt-2 h-14 w-full" />
    </Glass>
  )
}

export function InboxPanel() {
  const { t } = useTranslation()
  return (
    <Glass className="w-[250px] p-3.5">
      <div className="flex items-center gap-2">
        <NetBadge network="WA" />
        <span className="text-[11px] font-medium text-white/85">
          {t('public.landing.panels.inbox')}
        </span>
        <span className="ms-auto rounded-full bg-emerald-500/15 px-1.5 py-0.5 text-[9px] font-medium text-emerald-300">
          {t('public.landing.panels.inboxNew')}
        </span>
      </div>
      <div className="mt-2.5 rounded-xl rounded-tl-sm bg-white/[0.07] px-2.5 py-2 text-[11px] leading-snug text-white/85">
        {t('public.landing.panels.inboxMessage')}
      </div>
      <div className="mt-2 flex items-center gap-1.5 text-[10px] text-fuchsia-300">
        <MessageCircle className="size-3" />
        {t('public.landing.panels.inboxSuggest')}
      </div>
    </Glass>
  )
}

export function ApprovalPanel({ approved = false }: { approved?: boolean }) {
  const { t } = useTranslation()
  return (
    <Glass className="w-[240px] p-3.5">
      <div className="flex items-center gap-2">
        <div className="flex -space-x-1.5">
          <Avatar initials="NR" tone="bg-indigo-500" />
          <Avatar initials="TA" tone="bg-fuchsia-500" />
        </div>
        <div className="leading-tight">
          <p className="text-[11px] font-medium text-white/85">
            {approved
              ? t('public.landing.scene.mock.approved')
              : t('public.landing.panels.approval')}
          </p>
          <p className="text-[9.5px] text-white/45">{t('public.landing.panels.approver')}</p>
        </div>
        <span
          className={`ms-auto inline-flex size-6 items-center justify-center rounded-full transition-colors duration-500 ${approved ? 'bg-emerald-500 text-white' : 'bg-white/10 text-white/40'}`}
        >
          <Check className="size-3.5" strokeWidth={3} />
        </span>
      </div>
    </Glass>
  )
}

export function AdsPanel() {
  const { t } = useTranslation()
  return (
    <Glass className="w-[220px] p-3.5">
      <div className="flex items-center gap-2">
        <NetBadge network="FB" />
        <span className="text-[11px] font-medium text-white/85">
          {t('public.landing.panels.ads')}
        </span>
        <span className="ms-auto flex items-center gap-1 text-[9.5px] font-medium text-emerald-400">
          <span className="size-1.5 animate-pulse rounded-full bg-emerald-400" />
          {t('public.landing.panels.adsLive')}
        </span>
      </div>
      <div className="mt-2.5 h-1.5 overflow-hidden rounded-full bg-white/10">
        <div className="h-full w-[62%] rounded-full bg-gradient-to-r from-indigo-400 via-fuchsia-400 to-amber-300" />
      </div>
      <p className="mt-1.5 text-[10px] text-white/50">{t('public.landing.panels.adsCap')}</p>
    </Glass>
  )
}

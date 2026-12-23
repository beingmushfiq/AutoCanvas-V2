import {
  BarChart3,
  Bell,
  CalendarDays,
  Globe,
  Home,
  Inbox,
  LayoutGrid,
  Megaphone,
  Search,
  Send,
  Sparkles,
  Users,
} from 'lucide-react'
import type { ReactNode } from 'react'
import { useTranslation } from 'react-i18next'
import { Avatar, NetBadge, SampleChip, Sparkline } from './panels.tsx'
import { useWeekdays } from './motion.ts'

const NAV = [
  { key: 'home', icon: Home },
  { key: 'hub', icon: LayoutGrid },
  { key: 'calendar', icon: CalendarDays },
  { key: 'ai', icon: Sparkles },
  { key: 'inbox', icon: Inbox, badge: 3 },
  { key: 'ads', icon: Megaphone },
  { key: 'crm', icon: Users },
  { key: 'sites', icon: Globe },
  { key: 'analytics', icon: BarChart3 },
] as const

type PostKey = 'p1' | 'p2' | 'p3' | 'p4' | 'p5' | 'p6'
const POSTS: {
  key: PostKey
  day: number
  network: string
  time: 't1' | 't2' | 't3'
  art: string
  status: 'live' | 'scheduled'
}[] = [
  {
    key: 'p1',
    day: 0,
    network: 'IG',
    time: 't1',
    art: 'from-amber-300 via-orange-400 to-rose-500',
    status: 'live',
  },
  {
    key: 'p6',
    day: 0,
    network: 'FB',
    time: 't3',
    art: 'from-sky-400 to-indigo-600',
    status: 'scheduled',
  },
  {
    key: 'p2',
    day: 1,
    network: 'FB',
    time: 't2',
    art: 'from-stone-300 via-amber-700 to-stone-900',
    status: 'live',
  },
  {
    key: 'p3',
    day: 2,
    network: 'in',
    time: 't1',
    art: 'from-emerald-300 to-teal-700',
    status: 'live',
  },
  {
    key: 'p4',
    day: 3,
    network: 'IG',
    time: 't3',
    art: 'from-fuchsia-400 to-violet-700',
    status: 'scheduled',
  },
  {
    key: 'p5',
    day: 4,
    network: 'TT',
    time: 't2',
    art: 'from-cyan-300 via-sky-600 to-slate-900',
    status: 'scheduled',
  },
]

/**
 * The hero's giant product shot: a detailed AutoCanvas screen (sidebar, search, KPIs, week calendar,
 * AI assistant) drawn at a fixed 1180×660 design size inside a frame whose edge a light sweeps
 * around. Decorative and labelled as sample data; the caller hides it from assistive technology.
 */
export function AppWindow() {
  const { t } = useTranslation()
  const days = useWeekdays(5)
  const k = (key: string) => t(`public.landing.app.${key}` as never) as string

  return (
    <div className="light-sweep relative rounded-[24px] p-[1.5px] shadow-[0_60px_160px_-30px_rgb(99_102_241/0.55),0_30px_80px_-20px_rgb(0_0_0/0.9)]">
      <div className="flex h-[660px] w-[1180px] overflow-hidden rounded-[22.5px] bg-[#08081a]">
        {/* Sidebar */}
        <aside className="flex w-[200px] shrink-0 flex-col gap-0.5 border-e border-white/[0.06] bg-white/[0.015] p-3">
          <div className="mb-4 flex items-center gap-2 px-2 pt-1">
            <span className="size-5 rounded-md bg-gradient-to-br from-indigo-400 via-fuchsia-400 to-amber-300" />
            <span className="text-[13.5px] font-semibold tracking-tight text-white">
              AutoCanvas
            </span>
          </div>
          {NAV.map(({ key, icon: Icon, ...rest }) => {
            const active = key === 'hub'
            return (
              <span
                key={key}
                className={`flex items-center gap-2.5 rounded-lg px-2.5 py-2 text-[12.5px] ${
                  active ? 'bg-white/[0.08] font-medium text-white' : 'text-white/50'
                }`}
              >
                <Icon className={`size-4 ${active ? 'text-fuchsia-300' : ''}`} />
                {k(`nav.${key}`)}
                {'badge' in rest && (
                  <span className="ms-auto rounded-full bg-fuchsia-500/90 px-1.5 text-[10px] font-semibold text-white">
                    {rest.badge}
                  </span>
                )}
              </span>
            )
          })}
        </aside>

        <div className="flex min-w-0 flex-1 flex-col">
          {/* Top bar */}
          <div className="flex h-14 shrink-0 items-center gap-3 border-b border-white/[0.06] px-5">
            <div className="flex h-8 w-[300px] items-center gap-2 rounded-lg border border-white/[0.08] bg-white/[0.03] px-3 text-[12px] text-white/40">
              <Search className="size-3.5" />
              {k('search')}
              <span className="ms-auto rounded border border-white/10 px-1 font-mono text-[10px]">
                Ctrl K
              </span>
            </div>
            <SampleChip />
            <span className="ms-auto rounded-lg border border-white/[0.08] px-2.5 py-1 text-[11.5px] text-white/70">
              {k('workspace')}
            </span>
            <Bell className="size-4 text-white/50" />
            <div className="flex -space-x-1.5">
              <Avatar initials="NR" tone="bg-indigo-500" />
              <Avatar initials="TA" tone="bg-fuchsia-500" />
              <Avatar initials="SK" tone="bg-amber-500" />
            </div>
          </div>

          <div className="flex min-h-0 flex-1 gap-4 p-5">
            <div className="flex min-w-0 flex-1 flex-col gap-4">
              {/* Title and tabs */}
              <div className="flex items-end gap-5">
                <h3 className="text-[22px] font-semibold tracking-tight text-white">
                  {k('title')}
                </h3>
                <div className="flex gap-1 pb-0.5 text-[12px]">
                  {(['week', 'drafts', 'approvals'] as const).map((tab, i) => (
                    <span
                      key={tab}
                      className={`rounded-md px-2.5 py-1 ${i === 0 ? 'bg-white text-[#08081a]' : 'text-white/50'}`}
                    >
                      {k(`tabs.${tab}`)}
                    </span>
                  ))}
                </div>
              </div>

              {/* KPI row */}
              <div className="grid grid-cols-4 gap-3">
                <Kpi label={k('kpi.reach')} value={k('kpi.reachValue')} delta={k('kpi.reachDelta')}>
                  <Sparkline className="mt-1 h-7 w-full" />
                </Kpi>
                <Kpi
                  label={k('kpi.engagement')}
                  value={k('kpi.engagementValue')}
                  delta={k('kpi.engagementDelta')}
                >
                  <div className="mt-2 flex h-5 items-end gap-[3px]">
                    {[40, 55, 35, 70, 60, 85, 75].map((h, i) => (
                      <span
                        key={i}
                        className="flex-1 rounded-sm bg-gradient-to-t from-indigo-500/40 to-fuchsia-400/80"
                        style={{ height: `${h}%` }}
                      />
                    ))}
                  </div>
                </Kpi>
                <Kpi label={k('kpi.pending')} value={k('kpi.pendingValue')}>
                  <div className="mt-2 flex -space-x-1.5">
                    <Avatar initials="NR" tone="bg-indigo-500" />
                    <Avatar initials="TA" tone="bg-fuchsia-500" />
                  </div>
                </Kpi>
                <Kpi label={k('kpi.spend')} value={k('kpi.spendValue')}>
                  <div className="mt-2.5 h-1.5 overflow-hidden rounded-full bg-white/10">
                    <div className="h-full w-[62%] rounded-full bg-gradient-to-r from-indigo-400 via-fuchsia-400 to-amber-300" />
                  </div>
                  <p className="mt-1 text-[10px] text-white/45">{k('kpi.spendCap')}</p>
                </Kpi>
              </div>

              {/* Week calendar */}
              <div className="grid min-h-0 flex-1 grid-cols-5 gap-2">
                {days.map((day, d) => (
                  <div
                    key={day}
                    className="flex flex-col gap-2 rounded-xl border border-white/[0.05] bg-white/[0.02] p-2"
                  >
                    <span className="px-0.5 font-mono text-[10px] tracking-wider text-white/40 uppercase">
                      {day}
                    </span>
                    {POSTS.filter((p) => p.day === d).map((p) => (
                      <div
                        key={p.key}
                        className="overflow-hidden rounded-lg border border-white/[0.07] bg-[#0e0e22]"
                      >
                        <div className={`h-12 bg-gradient-to-br ${p.art}`} />
                        <div className="p-1.5">
                          <div className="flex items-center gap-1">
                            <NetBadge network={p.network} />
                            <span className="text-[9.5px] text-white/45">
                              {k(`times.${p.time}`)}
                            </span>
                          </div>
                          <p className="mt-1 text-[10.5px] leading-snug font-medium text-white/85">
                            {t(`public.landing.scene.mock.posts.${p.key}`)}
                          </p>
                          <span
                            className={`mt-1 flex items-center gap-1 text-[9px] font-medium ${p.status === 'live' ? 'text-emerald-400' : 'text-white/45'}`}
                          >
                            <span
                              className={`size-1.5 rounded-full ${p.status === 'live' ? 'bg-emerald-400' : 'bg-white/30'}`}
                            />
                            {p.status === 'live'
                              ? t('public.landing.scene.mock.live')
                              : t('public.landing.scene.mock.scheduled')}
                          </span>
                        </div>
                      </div>
                    ))}
                  </div>
                ))}
              </div>
            </div>

            {/* AI assistant */}
            <div className="flex w-[250px] shrink-0 flex-col gap-3 rounded-2xl border border-white/[0.07] bg-gradient-to-b from-indigo-500/[0.08] to-fuchsia-500/[0.04] p-3.5">
              <div className="flex items-center gap-1.5 text-[12px] font-medium text-white">
                <Sparkles className="size-3.5 text-fuchsia-300" />
                {k('assistant')}
              </div>
              <div className="self-end rounded-xl rounded-br-sm bg-white/[0.09] px-2.5 py-2 text-[11px] leading-snug text-white/85">
                {k('prompt')}
              </div>
              <div className="rounded-xl rounded-bl-sm border border-white/[0.07] bg-[#0e0e22] px-2.5 py-2">
                <p className="font-mono text-[9px] tracking-wider text-fuchsia-300 uppercase">
                  {t('public.landing.scene.mock.draftLabel')}
                </p>
                <p className="mt-1 text-[11px] leading-relaxed text-white/85">
                  {t('public.landing.scene.mock.draftText')}
                </p>
                <p className="mt-1.5 text-[10px] text-emerald-400">
                  ✓ {t('public.landing.scene.mock.checks')}
                </p>
              </div>
              <span className="mt-auto inline-flex items-center justify-center gap-1.5 rounded-lg bg-white py-2 text-[11.5px] font-semibold text-[#08081a]">
                <Send className="size-3.5" />
                {k('sendForApproval')}
              </span>
            </div>
          </div>
        </div>
      </div>
    </div>
  )
}

function Kpi({
  label,
  value,
  delta,
  children,
}: {
  label: string
  value: string
  delta?: string
  children?: ReactNode
}) {
  return (
    <div className="rounded-xl border border-white/[0.07] bg-white/[0.03] p-3">
      <p className="text-[10.5px] text-white/50">{label}</p>
      <div className="mt-0.5 flex items-baseline gap-1.5">
        <span className="text-[19px] font-semibold tracking-tight text-white">{value}</span>
        {delta && <span className="text-[10.5px] font-medium text-emerald-400">{delta}</span>}
      </div>
      {children}
    </div>
  )
}

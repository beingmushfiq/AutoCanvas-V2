import { MessageCircle } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { WaCampaigns } from './WaCampaigns.tsx'
import { WaContacts } from './WaContacts.tsx'
import { WaFlows } from './WaFlows.tsx'
import { WaInbox } from './WaInbox.tsx'
import { WaSetup } from './WaSetup.tsx'
import { WaTemplates } from './WaTemplates.tsx'
import { useWaOverview } from './waApi.ts'

const TABS = ['inbox', 'contacts', 'templates', 'flows', 'campaigns', 'setup'] as const

/** WhatsApp Business (WHATSAPP_AUTOMATION.md §8): inbox, consent, templates, flows, campaigns, numbers. */
export function WhatsAppPage() {
  const { t, i18n } = useTranslation()
  useDocumentTitle(t('nav.modules.whatsapp.label'))
  const { active, can } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const overview = useWaOverview(active.id)
  const manage = can('whatsapp.manage')
  const inbox = can('inbox.moderate')
  const tabs = TABS.filter((k) =>
    ['inbox', 'contacts'].includes(k) ? inbox : k === 'setup' ? true : manage,
  )
  const requested = params.get('tab') ?? ''
  const tab = (tabs as readonly string[]).includes(requested) ? requested : (tabs[0] ?? 'setup')

  if (!active.features.includes('whatsapp')) {
    return (
      <div className="page-frame">
        <EmptyState icon={MessageCircle} title={t('wa.offTitle')} body={t('wa.offBody')} />
      </div>
    )
  }
  if (overview.isPending) return <LoadingState />
  if (!overview.data)
    return (
      <div className="page-frame">
        <FormAlert error={overview.error} />
      </div>
    )
  const o = overview.data
  const n = (v: number) => v.toLocaleString(i18n.language)
  const delivered =
    (o.last_30_days.sent_by_status.delivered ?? 0) + (o.last_30_days.sent_by_status.read ?? 0)

  return (
    <div className="page-frame">
      <PageHeader title={t('nav.modules.whatsapp.label')} description={t('wa.description')} />
      {o.numbers.some((x) => x.account.simulated) && (
        <div className="mb-4">
          <Notice>{t('wa.simulatedNotice')}</Notice>
        </div>
      )}
      {o.numbers.length > 0 && (
        <dl className="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-4">
          {[
            [t('wa.stats.open'), n(o.open_conversations)],
            [t('wa.stats.review'), n(o.needs_review)],
            [t('wa.stats.delivered'), n(delivered)],
            [t('wa.stats.optOuts'), n(o.last_30_days.opt_outs)],
          ].map(([label, value]) => (
            <div key={label} className="rounded-card border border-border bg-surface p-4">
              <dt className="text-[13px] text-fg-muted">{label}</dt>
              <dd className="mt-1 text-[28px] leading-8 font-semibold tracking-[-0.02em] tabular-nums">
                {value}
              </dd>
            </div>
          ))}
        </dl>
      )}
      <Tabs
        label={t('nav.modules.whatsapp.label')}
        value={tab}
        onValueChange={(v) => setParams(v === tabs[0] ? {} : { tab: v }, { replace: true })}
        tabs={tabs.map((k) => ({
          value: k,
          label:
            k === 'inbox' && o.needs_review > 0
              ? `${t('wa.tabs.inbox')} (${o.needs_review})`
              : t(`wa.tabs.${k}`),
          content:
            k !== tab ? null : o.numbers.length === 0 && k !== 'setup' ? (
              // Nothing works without a number: every tab but Setup says so and points there.
              <EmptyState
                icon={MessageCircle}
                title={t('wa.noNumberTitle')}
                body={t('wa.noNumberBody')}
                action={
                  <Button size="sm" variant="primary" onClick={() => setParams({ tab: 'setup' })}>
                    {t('wa.goToSetup')}
                  </Button>
                }
              />
            ) : k === 'inbox' ? (
              <WaInbox numbers={o.numbers} />
            ) : k === 'contacts' ? (
              <WaContacts />
            ) : k === 'templates' ? (
              <WaTemplates numbers={o.numbers} />
            ) : k === 'flows' ? (
              <WaFlows numbers={o.numbers} />
            ) : k === 'campaigns' ? (
              <WaCampaigns numbers={o.numbers} />
            ) : (
              <WaSetup numbers={o.numbers} />
            ),
        }))}
      />
    </div>
  )
}

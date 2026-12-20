import { ArrowLeft, ExternalLink, Globe } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { SiteAnalytics } from './SiteAnalytics.tsx'
import { SiteBrief } from './SiteBrief.tsx'
import { SiteCms } from './SiteCms.tsx'
import { SiteDesign } from './SiteDesign.tsx'
import { SiteForms } from './SiteForms.tsx'
import { SitePages } from './SitePages.tsx'
import { SitePublish } from './SitePublish.tsx'
import { SiteSeo } from './SiteSeo.tsx'
import { useSite } from './webApi.ts'

const TABS = ['pages', 'brief', 'design', 'seo', 'forms', 'cms', 'analytics', 'publish'] as const

/** One site: brief and plan, pages and revisions, theme, SEO, forms and publishing. */
export function SitePage() {
  const { t } = useTranslation()
  const { projectId = '' } = useParams()
  const { active } = useWorkspace()
  const site = useSite(active.id, projectId)
  const [params, setParams] = useSearchParams()
  useDocumentTitle(site.data?.name ?? t('nav.modules.websites.label'))
  const requested = params.get('tab') ?? ''
  const tab = (TABS as readonly string[]).includes(requested) ? requested : 'pages'

  if (!active.features.includes('website')) {
    return (
      <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
        <EmptyState icon={Globe} title={t('site.offTitle')} body={t('site.offBody')} />
      </div>
    )
  }
  if (site.isPending) return <LoadingState />
  if (!site.data)
    return (
      <div className="p-8">
        <FormAlert error={site.error} />
      </div>
    )
  const s = site.data

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <Link
        to="/websites"
        className="mb-3 inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
      >
        <ArrowLeft aria-hidden className="size-4" />
        {t('site.back')}
      </Link>
      <PageHeader
        title={s.name}
        description={[
          t(`site.types.${s.site_type}`),
          s.client_name ? t('site.forClient', { name: s.client_name }) : null,
        ]
          .filter(Boolean)
          .join(' · ')}
        actions={
          s.live_url ? (
            <a
              href={s.live_url}
              target="_blank"
              rel="noreferrer"
              className="inline-flex items-center gap-1 text-sm text-accent hover:underline"
            >
              {t('site.openLive')}
              <ExternalLink aria-hidden className="size-4" />
            </a>
          ) : null
        }
      />
      {s.hosting?.simulated && (
        <div className="mb-4">
          <Notice>{t('site.simulatedNotice')}</Notice>
        </div>
      )}
      {s.health.status === 'down' && (
        <div className="mb-4">
          <Notice tone="warning">{t('site.downNotice', { error: s.health.error ?? '' })}</Notice>
        </div>
      )}
      <Tabs
        label={s.name}
        value={tab}
        onValueChange={(v) => setParams(v === 'pages' ? {} : { tab: v }, { replace: true })}
        tabs={TABS.map((k) => ({
          value: k,
          label:
            k === 'pages' && s.counts.in_review > 0
              ? `${t('site.tabs.pages')} (${s.counts.in_review})`
              : k === 'forms' && s.counts.new_submissions > 0
                ? `${t('site.tabs.forms')} (${s.counts.new_submissions})`
                : t(`site.tabs.${k}`),
          content:
            k !== tab ? null : k === 'pages' ? (
              <SitePages site={s} />
            ) : k === 'brief' ? (
              <SiteBrief site={s} />
            ) : k === 'design' ? (
              <SiteDesign site={s} />
            ) : k === 'seo' ? (
              <SiteSeo site={s} />
            ) : k === 'forms' ? (
              <SiteForms site={s} />
            ) : k === 'cms' ? (
              <SiteCms site={s} />
            ) : k === 'analytics' ? (
              <SiteAnalytics site={s} />
            ) : (
              <SitePublish site={s} />
            ),
        }))}
      />
    </div>
  )
}

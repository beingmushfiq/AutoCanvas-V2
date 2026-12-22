import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { AiSettings } from '../ai/AiSettings.tsx'
import { NotificationSettings } from './NotificationSettings.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { ConnectionsSettings } from '../connections/ConnectionsSettings.tsx'
import { AuditLogSettings } from './AuditLogSettings.tsx'
import { ProfileSettings } from './ProfileSettings.tsx'
import { SecuritySettings } from './SecuritySettings.tsx'
import { WorkspaceSettings } from './WorkspaceSettings.tsx'

export function SettingsPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.settings.label'))
  const [params, setParams] = useSearchParams()
  const { can } = useWorkspace()

  const tabs = [
    { value: 'profile', label: t('settings.tabs.profile'), content: <ProfileSettings /> },
    { value: 'security', label: t('settings.tabs.security'), content: <SecuritySettings /> },
    { value: 'workspace', label: t('settings.tabs.workspace'), content: <WorkspaceSettings /> },
    {
      value: 'connections',
      label: t('settings.tabs.connections'),
      content: <ConnectionsSettings />,
    },
    {
      value: 'notifications',
      label: t('settings.tabs.notifications'),
      content: <NotificationSettings />,
    },
    { value: 'ai', label: t('settings.tabs.ai'), content: <AiSettings /> },
    ...(can('audit.view')
      ? [{ value: 'audit', label: t('settings.tabs.audit'), content: <AuditLogSettings /> }]
      : []),
  ]
  const requested = params.get('tab')
  const value = tabs.some((tab) => tab.value === requested) ? (requested as string) : 'profile'

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-7 md:px-8 md:py-9">
      <PageHeader
        eyebrow={t('nav.groups.admin')}
        title={t('nav.modules.settings.label')}
        description={t('settings.description')}
      />
      <Tabs
        label={t('nav.modules.settings.label')}
        tabs={tabs}
        value={value}
        onValueChange={(next) => setParams({ tab: next }, { replace: true })}
      />
    </div>
  )
}

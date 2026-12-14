import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { MediaLibraryPage } from '../media/MediaLibraryPage.tsx'
import { PostsList } from './PostsList.tsx'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Link } from 'react-router'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'

/** Content Library: posts and media (Design.md §4.7). */
export function LibraryPage() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const { can } = useWorkspace()
  useDocumentTitle(t('nav.modules.library.label'))
  const value = params.get('tab') === 'media' ? 'media' : 'posts'

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        title={t('nav.modules.library.label')}
        description={t('content.libraryDescription')}
        actions={
          value === 'posts' && can('content.create') ? (
            <Button asChild variant="primary">
              <Link to="/content/new">{t('content.create')}</Link>
            </Button>
          ) : undefined
        }
      />
      <Tabs
        label={t('nav.modules.library.label')}
        value={value}
        onValueChange={(next) => setParams({ tab: next }, { replace: true })}
        tabs={[
          { value: 'posts', label: t('content.posts'), content: <PostsList /> },
          { value: 'media', label: t('content.media'), content: <MediaLibraryPage embedded /> },
        ]}
      />
    </div>
  )
}

import { ChevronLeft } from 'lucide-react'
import { useTranslation } from 'react-i18next'
import { Link, useParams, useSearchParams } from 'react-router'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Tabs } from '../../components/ui/Tabs.tsx'
import { ApiError } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { NotFoundPage } from '../../app/pages/NotFoundPage.tsx'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { BrandAvatar } from './BrandAvatar.tsx'
import { BrandDetailsForm } from './BrandDetailsForm.tsx'
import { useBrand } from './brandsApi.ts'
import { ProfileEditor } from './ProfileEditor.tsx'
import { ProfileStatusBadge } from './ProfileStatusBadge.tsx'
import { VersionHistory } from './VersionHistory.tsx'

export function BrandDetailPage() {
  const { t } = useTranslation()
  const { brandId = '' } = useParams()
  const { active } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const brand = useBrand(active.id, brandId)
  useDocumentTitle(brand.data?.name ?? t('nav.modules.brands.label'))

  if (brand.isPending)
    return (
      <div className="page-frame">
        <LoadingState />
      </div>
    )
  if (brand.error instanceof ApiError && brand.error.status === 404) return <NotFoundPage />
  if (brand.isError)
    return (
      <ErrorState
        requestId={brand.error instanceof ApiError ? brand.error.requestId : undefined}
        onRetry={() => void brand.refetch()}
      />
    )

  const b = brand.data
  const tabs = [
    { value: 'profile', label: t('brands.tabs.profile'), content: <ProfileEditor brand={b} /> },
    { value: 'details', label: t('brands.tabs.details'), content: <BrandDetailsForm brand={b} /> },
    { value: 'history', label: t('brands.tabs.history'), content: <VersionHistory brand={b} /> },
  ]
  const requested = params.get('tab')
  const value = tabs.some((tab) => tab.value === requested) ? (requested as string) : 'profile'

  return (
    <div className="page-frame page-frame-narrow">
      <nav aria-label={t('brands.breadcrumb')} className="mb-4">
        <Link
          to="/brands"
          className="inline-flex items-center gap-1 text-sm text-fg-muted hover:text-fg"
        >
          <ChevronLeft aria-hidden className="size-4 rtl:-scale-x-100" />
          {t('nav.modules.brands.label')}
        </Link>
      </nav>
      <div className="mb-6 flex flex-wrap items-center gap-4">
        <BrandAvatar brand={b} size="lg" />
        <div className="min-w-0 flex-1">
          <h1 className="truncate text-xl leading-7 font-semibold tracking-[-0.01em] text-fg">
            {b.name}
          </h1>
          <div className="mt-1">
            <ProfileStatusBadge brand={b} />
          </div>
        </div>
      </div>
      <Tabs
        label={b.name}
        tabs={tabs}
        value={value}
        onValueChange={(next) => setParams({ tab: next }, { replace: true })}
      />
    </div>
  )
}

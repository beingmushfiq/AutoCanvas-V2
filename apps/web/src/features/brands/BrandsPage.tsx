import { Palette, Plus } from 'lucide-react'
import { useState } from 'react'
import { useTranslation } from 'react-i18next'
import { Link, useSearchParams } from 'react-router'
import { PageHeader } from '../../app/pages/PageHeader.tsx'
import { EmptyState } from '../../components/states/EmptyState.tsx'
import { ErrorState } from '../../components/states/ErrorState.tsx'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { ApiError } from '../../lib/api.ts'
import { useDocumentTitle } from '../../lib/hooks/useDocumentTitle.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { BrandAvatar } from './BrandAvatar.tsx'
import { useBrands } from './brandsApi.ts'
import { CreateBrandDialog } from './CreateBrandDialog.tsx'
import { ProfileStatusBadge } from './ProfileStatusBadge.tsx'

export function BrandsPage() {
  const { t } = useTranslation()
  useDocumentTitle(t('nav.modules.brands.label'))
  const { active, can } = useWorkspace()
  const [params, setParams] = useSearchParams()
  const [showArchived, setShowArchived] = useState(false)
  const brands = useBrands(active.id, showArchived ? 'archived' : 'active')
  const creating = params.get('create') === '1' && can('brand.manage')
  const setCreating = (open: boolean) => setParams(open ? { create: '1' } : {}, { replace: true })

  return (
    <div className="mx-auto w-full max-w-6xl px-4 py-6 md:px-8 md:py-8">
      <PageHeader
        eyebrow={t('nav.groups.create')}
        title={t('nav.modules.brands.label')}
        description={t('brands.description', { workspace: active.name })}
        actions={
          can('brand.manage') ? (
            <Button
              variant="primary"
              icon={<Plus aria-hidden className="size-4" />}
              onClick={() => setCreating(true)}
            >
              {t('brands.create.button')}
            </Button>
          ) : undefined
        }
      />
      <div className="mb-4 flex items-center gap-2 text-sm">
        <label className="flex items-center gap-2 text-fg-muted">
          <input
            type="checkbox"
            className="size-4 accent-(--accent)"
            checked={showArchived}
            onChange={(e) => setShowArchived(e.target.checked)}
          />
          {t('brands.showArchived')}
        </label>
      </div>

      {brands.isPending && <LoadingState />}
      {brands.isError && (
        <ErrorState
          requestId={brands.error instanceof ApiError ? brands.error.requestId : undefined}
          onRetry={() => void brands.refetch()}
        />
      )}
      {brands.isSuccess && brands.data.length === 0 && (
        <div className="rounded-card border border-dashed border-border bg-surface">
          <EmptyState
            icon={Palette}
            title={showArchived ? t('brands.emptyArchived') : t('brands.emptyTitle')}
            body={showArchived ? undefined : t('brands.emptyBody')}
            action={
              !showArchived && can('brand.manage') ? (
                <Button variant="primary" onClick={() => setCreating(true)}>
                  {t('brands.create.button')}
                </Button>
              ) : undefined
            }
          />
        </div>
      )}
      {brands.isSuccess && brands.data.length > 0 && (
        <ul className="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
          {brands.data.map((brand) => (
            <li key={brand.id}>
              <Link
                to={`/brands/${brand.id}`}
                className="group flex h-full flex-col gap-3 rounded-card border border-border bg-surface p-5 shadow-card transition-[transform,border-color,box-shadow] duration-150 hover:-translate-y-0.5 hover:border-accent/40 hover:shadow-lift"
              >
                <div className="flex items-center gap-3">
                  <BrandAvatar brand={brand} />
                  <div className="min-w-0">
                    <h2 className="truncate font-semibold text-fg">{brand.name}</h2>
                    {brand.category && (
                      <p className="truncate text-sm text-fg-muted">{brand.category}</p>
                    )}
                  </div>
                </div>
                {brand.description && (
                  <p className="line-clamp-2 text-sm text-fg-muted">{brand.description}</p>
                )}
                <div className="mt-auto">
                  <ProfileStatusBadge brand={brand} />
                </div>
              </Link>
            </li>
          ))}
        </ul>
      )}
      <CreateBrandDialog open={creating} onOpenChange={setCreating} />
    </div>
  )
}

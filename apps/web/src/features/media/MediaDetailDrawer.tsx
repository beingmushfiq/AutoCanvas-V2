import { useMutation, useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { useActiveBrand } from '../brands/activeBrand.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { formatBytes, mediaKeys, type MediaAsset } from './mediaApi.ts'

export function MediaDetailDrawer({
  asset,
  onOpenChange,
}: {
  asset: MediaAsset | null
  onOpenChange: (open: boolean) => void
}) {
  const { t, i18n } = useTranslation()
  const queryClient = useQueryClient()
  const { active, can } = useWorkspace()
  const { brands } = useActiveBrand()
  const [confirmDelete, setConfirmDelete] = useState(false)
  const form = useForm({
    values: {
      alt_text: asset?.alt_text ?? '',
      rights_status: asset?.rights_status ?? 'owned',
      brand_id: asset?.brand_id ?? '',
    },
  })
  const path = { params: { path: { workspaceId: active.id, assetId: asset?.id ?? '' } } }
  const refresh = () => queryClient.invalidateQueries({ queryKey: mediaKeys.all(active.id) })

  const save = useMutation({
    mutationFn: async (v: { alt_text: string; rights_status: string; brand_id: string }) =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/media/{assetId}', {
          ...path,
          body: {
            alt_text: v.alt_text || null,
            rights_status: v.rights_status as 'owned',
            brand_id: v.brand_id || null,
          },
        }),
      ),
    onSuccess: refresh,
  })
  const remove = useMutation({
    mutationFn: async () =>
      unwrap(await api.DELETE('/workspaces/{workspaceId}/media/{assetId}', path)),
    onSuccess: async () => {
      setConfirmDelete(false)
      onOpenChange(false)
      await refresh()
    },
  })

  return (
    <Dialog
      variant="drawer-end"
      open={asset !== null}
      onOpenChange={(open) => {
        if (!open) {
          setConfirmDelete(false)
          save.reset()
        }
        onOpenChange(open)
      }}
      title={asset?.filename ?? ''}
    >
      {asset && (
        <div className="flex flex-col gap-4">
          {asset.urls.original && (
            <img
              src={asset.urls.original}
              alt={asset.alt_text || ''}
              className="max-h-72 w-full rounded-control border border-border bg-surface-muted object-contain"
            />
          )}
          <dl className="grid grid-cols-2 gap-x-3 gap-y-1 text-sm">
            <dt className="text-fg-muted">{t('media.detail.type')}</dt>
            <dd>{asset.mime_type ?? '—'}</dd>
            <dt className="text-fg-muted">{t('media.detail.size')}</dt>
            <dd className="tabular">{formatBytes(asset.size_bytes, i18n.language)}</dd>
            <dt className="text-fg-muted">{t('media.detail.dimensions')}</dt>
            <dd className="tabular">
              {asset.width && asset.height ? `${asset.width} × ${asset.height}` : '—'}
            </dd>
          </dl>
          <form
            noValidate
            onSubmit={form.handleSubmit((v) => save.mutate(v))}
            className="flex flex-col gap-4"
          >
            <FormAlert error={save.error} />
            <fieldset disabled={!can('content.edit')} className="flex flex-col gap-4">
              <TextArea
                label={t('media.detail.altText')}
                hint={t('media.detail.altTextHint')}
                rows={2}
                {...form.register('alt_text')}
              />
              <NativeSelect
                label={t('media.detail.rights')}
                options={['owned', 'licensed', 'unknown'].map((v) => ({
                  value: v,
                  label: t(`media.rights.${v as 'owned'}`),
                }))}
                {...form.register('rights_status')}
              />
              <NativeSelect
                label={t('media.detail.brand')}
                options={[
                  { value: '', label: t('media.detail.noBrand') },
                  ...brands.map((b) => ({ value: b.id, label: b.name })),
                ]}
                {...form.register('brand_id')}
              />
            </fieldset>
            {can('content.edit') && (
              <div className="flex items-center gap-2">
                <Button
                  type="submit"
                  variant="primary"
                  loading={save.isPending}
                  disabled={!form.formState.isDirty}
                >
                  {t('common.save')}
                </Button>
                {save.isSuccess && !form.formState.isDirty && (
                  <span role="status" className="text-sm text-success">
                    {t('settings.saved')}
                  </span>
                )}
              </div>
            )}
          </form>
          {can('content.delete') && (
            <div className="border-t border-border pt-4">
              <FormAlert error={remove.error} />
              {confirmDelete ? (
                <div className="flex flex-col gap-2">
                  <p className="text-sm text-fg">{t('media.detail.deleteConfirm')}</p>
                  <div className="flex gap-2">
                    <Button
                      variant="danger"
                      loading={remove.isPending}
                      onClick={() => remove.mutate()}
                    >
                      {t('media.detail.delete')}
                    </Button>
                    <Button variant="ghost" onClick={() => setConfirmDelete(false)}>
                      {t('common.cancel')}
                    </Button>
                  </div>
                </div>
              ) : (
                <Button
                  variant="ghost"
                  className="text-danger"
                  onClick={() => setConfirmDelete(true)}
                >
                  {t('media.detail.delete')}
                </Button>
              )}
            </div>
          )}
        </div>
      )}
    </Dialog>
  )
}

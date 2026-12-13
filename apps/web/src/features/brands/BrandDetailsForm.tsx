import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { MediaPickerDialog } from '../media/MediaPickerDialog.tsx'
import { TimezoneField } from '../settings/TimezoneField.tsx'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { BrandAvatar } from './BrandAvatar.tsx'
import { brandKeys, type Brand } from './brandsApi.ts'

const schema = z.object({
  name: z.string().trim().min(2).max(120),
  description: z.string().max(5000),
  website_url: z.union([z.literal(''), z.url({ protocol: /^https?$/ })]),
  category: z.string().trim().max(120),
  timezone: z.string().min(1),
})

export function BrandDetailsForm({ brand }: { brand: Brand }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const editable = can('brand.manage')
  const [failure, setFailure] = useState<unknown>(null)
  const [picking, setPicking] = useState(false)
  const form = useForm({
    resolver: zodResolver(schema),
    values: {
      name: brand.name,
      description: brand.description ?? '',
      website_url: brand.website_url ?? '',
      category: brand.category ?? '',
      timezone: brand.timezone,
    },
  })
  const { errors } = form.formState
  const path = { params: { path: { workspaceId: active.id, brandId: brand.id } } }

  const patch = async (body: Record<string, unknown>, done: string) => {
    setFailure(null)
    try {
      unwrap(await api.PATCH('/workspaces/{workspaceId}/brands/{brandId}', { ...path, body }))
      await Promise.all([
        queryClient.invalidateQueries({ queryKey: brandKeys.detail(active.id, brand.id) }),
        queryClient.invalidateQueries({ queryKey: brandKeys.all(active.id) }),
      ])
      notify({ title: done, tone: 'success' })
      return true
    } catch (error) {
      if (
        !applyFieldErrors(error, form.setError, [
          'name',
          'description',
          'website_url',
          'category',
          'timezone',
        ])
      )
        setFailure(error)
      return false
    }
  }

  const submit = form.handleSubmit(async (values) => {
    await patch(
      {
        ...values,
        description: values.description || null,
        website_url: values.website_url || null,
        category: values.category || null,
      },
      t('settings.saved'),
    )
  })

  return (
    <div className="flex flex-col gap-5">
      <Card title={t('brands.details.logo')}>
        <div className="flex flex-wrap items-center gap-4">
          <BrandAvatar brand={brand} size="lg" />
          {editable && (
            <div className="flex gap-2">
              <Button size="sm" onClick={() => setPicking(true)}>
                {brand.logo ? t('brands.details.changeLogo') : t('brands.details.chooseLogo')}
              </Button>
              {brand.logo && (
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() =>
                    void patch({ logo_asset_id: null }, t('brands.details.logoRemoved'))
                  }
                >
                  {t('brands.details.removeLogo')}
                </Button>
              )}
            </div>
          )}
        </div>
      </Card>

      <Card title={t('brands.details.title')}>
        <form noValidate onSubmit={submit} className="flex max-w-xl flex-col gap-4">
          <FormAlert error={failure} />
          <fieldset disabled={!editable} className="flex flex-col gap-4">
            <TextField
              label={t('brands.fields.name')}
              error={errors.name && t('validation.brandName')}
              {...form.register('name')}
            />
            <TextArea
              label={t('brands.fields.description')}
              rows={3}
              {...form.register('description')}
            />
            <TextField
              label={t('brands.fields.website')}
              type="url"
              error={errors.website_url && t('validation.url')}
              {...form.register('website_url')}
            />
            <TextField label={t('brands.fields.category')} {...form.register('category')} />
            <TimezoneField error={errors.timezone?.message} {...form.register('timezone')} />
          </fieldset>
          {editable && (
            <div className="flex flex-wrap gap-2">
              <Button
                type="submit"
                variant="primary"
                loading={form.formState.isSubmitting}
                disabled={!form.formState.isDirty}
              >
                {t('common.save')}
              </Button>
              <Button
                variant={brand.status === 'archived' ? 'secondary' : 'ghost'}
                onClick={() =>
                  void patch(
                    { status: brand.status === 'archived' ? 'active' : 'archived' },
                    brand.status === 'archived'
                      ? t('brands.details.restored')
                      : t('brands.details.archived'),
                  )
                }
              >
                {brand.status === 'archived'
                  ? t('brands.details.restore')
                  : t('brands.details.archive')}
              </Button>
            </div>
          )}
        </form>
      </Card>

      <MediaPickerDialog
        open={picking}
        onOpenChange={setPicking}
        title={t('brands.details.chooseLogo')}
        onPick={(asset) => {
          setPicking(false)
          void patch({ logo_asset_id: asset.id }, t('brands.details.logoSet'))
        }}
      />
    </div>
  )
}

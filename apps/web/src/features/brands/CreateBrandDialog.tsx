import { zodResolver } from '@hookform/resolvers/zod'
import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import { useForm } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { useNavigate } from 'react-router'
import { z } from 'zod'
import { Button } from '../../components/ui/Button.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, unwrap } from '../../lib/api.ts'
import { applyFieldErrors } from '../../lib/forms.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { useActiveBrand } from './activeBrand.ts'
import { brandKeys } from './brandsApi.ts'

const schema = z.object({
  name: z.string().trim().min(2).max(120),
  website_url: z.union([z.literal(''), z.url({ protocol: /^https?$/ })]),
  category: z.string().trim().max(120),
})

export function CreateBrandDialog({
  open,
  onOpenChange,
}: {
  open: boolean
  onOpenChange: (open: boolean) => void
}) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const queryClient = useQueryClient()
  const { active } = useWorkspace()
  const { setActive } = useActiveBrand()
  const [failure, setFailure] = useState<unknown>(null)
  const form = useForm({
    resolver: zodResolver(schema),
    defaultValues: { name: '', website_url: '', category: '' },
  })
  const { errors } = form.formState

  const submit = form.handleSubmit(async ({ name, website_url, category }) => {
    setFailure(null)
    try {
      const brand = unwrap(
        await api.POST('/workspaces/{workspaceId}/brands', {
          params: { path: { workspaceId: active.id } },
          body: { name, website_url: website_url || undefined, category: category || undefined },
        }),
      ).data
      await queryClient.invalidateQueries({ queryKey: brandKeys.all(active.id) })
      setActive(brand.id)
      form.reset()
      onOpenChange(false)
      await navigate(`/brands/${brand.id}?tab=profile`)
    } catch (error) {
      if (!applyFieldErrors(error, form.setError, ['name', 'website_url', 'category']))
        setFailure(error)
    }
  })

  return (
    <Dialog
      open={open}
      onOpenChange={onOpenChange}
      title={t('brands.create.title')}
      description={t('brands.create.description')}
    >
      <form noValidate onSubmit={submit} className="flex flex-col gap-4">
        <FormAlert error={failure} />
        <TextField
          label={t('brands.fields.name')}
          error={errors.name && t('validation.brandName')}
          {...form.register('name')}
        />
        <TextField
          label={t('brands.fields.website')}
          type="url"
          placeholder="https://"
          error={errors.website_url && t('validation.url')}
          {...form.register('website_url')}
        />
        <TextField
          label={t('brands.fields.category')}
          hint={t('brands.fields.categoryHint')}
          {...form.register('category')}
        />
        <div className="flex justify-end gap-2">
          <Button variant="ghost" onClick={() => onOpenChange(false)}>
            {t('common.cancel')}
          </Button>
          <Button type="submit" variant="primary" loading={form.formState.isSubmitting}>
            {t('brands.create.submit')}
          </Button>
        </div>
      </form>
    </Dialog>
  )
}

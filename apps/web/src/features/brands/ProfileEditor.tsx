import { useQueryClient } from '@tanstack/react-query'
import { useState } from 'react'
import {
  useFieldArray,
  useForm,
  useWatch,
  type Control,
  type UseFormRegister,
} from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { useToast } from '../../components/ui/Toast.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { brandKeys, emptyProfile, type Brand, type ProfileData } from './brandsApi.ts'
import { AddRowButton, LinesField, RepeatRow } from './profileFields.tsx'

type Form = ReturnType<typeof emptyProfile>

function toForm(profile: ProfileData | undefined): Form {
  const empty = emptyProfile()
  return {
    ...empty,
    ...(profile ?? {}),
    colors: { ...empty.colors, ...(profile?.colors ?? {}) },
    fonts: { ...empty.fonts, ...(profile?.fonts ?? {}) },
    location: { ...empty.location, ...(profile?.location ?? {}) },
    voice: { ...empty.voice, ...(profile?.voice ?? {}) },
  } as Form
}

/**
 * Edits the brand profile as a draft version. Saving sends the whole document with the draft's
 * revision, so a concurrent edit is reported instead of overwritten. Approving freezes the draft.
 */
export function ProfileEditor({ brand }: { brand: Brand }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const queryClient = useQueryClient()
  const { notify } = useToast()
  const editable = can('brand.manage') && brand.status === 'active'
  const draft = brand.draft_profile
  const base = draft ?? brand.approved_profile
  const [failure, setFailure] = useState<unknown>(null)
  const [busy, setBusy] = useState<'save' | 'approve' | 'discard' | null>(null)

  const form = useForm<Form>({ values: toForm(base?.profile) })
  const { control, register, formState } = form
  const path = { params: { path: { workspaceId: active.id, brandId: brand.id } } }
  const refresh = () =>
    Promise.all([
      queryClient.invalidateQueries({ queryKey: brandKeys.detail(active.id, brand.id) }),
      queryClient.invalidateQueries({ queryKey: brandKeys.versions(active.id, brand.id) }),
      queryClient.invalidateQueries({ queryKey: brandKeys.all(active.id) }),
    ])

  const run = async (
    kind: 'save' | 'approve' | 'discard',
    action: () => Promise<unknown>,
    done: string,
  ) => {
    setFailure(null)
    setBusy(kind)
    try {
      await action()
      await refresh()
      notify({ title: done, tone: 'success' })
    } catch (error) {
      if (error instanceof ApiError && error.status === 422 && error.code === 'validation_failed') {
        for (const [field, messages] of Object.entries(error.fieldErrors)) {
          if (field.startsWith('profile.') && messages[0])
            form.setError(field.slice(8) as never, { type: 'server', message: messages[0] })
        }
      }
      setFailure(error)
    } finally {
      setBusy(null)
    }
  }

  const save = form.handleSubmit((values) =>
    run(
      'save',
      async () =>
        unwrap(
          await api.PUT('/workspaces/{workspaceId}/brands/{brandId}/profile/draft', {
            ...path,
            body: { revision: draft?.revision ?? 0, profile: values },
          }),
        ),
      t('brands.profile.saved'),
    ),
  )
  const approve = () =>
    run(
      'approve',
      async () =>
        unwrap(
          await api.POST('/workspaces/{workspaceId}/brands/{brandId}/profile/draft/approve', {
            ...path,
            body: { revision: draft?.revision ?? 0 },
          }),
        ),
      t('brands.profile.approvedToast'),
    )
  const discard = () =>
    run(
      'discard',
      async () =>
        unwrap(await api.DELETE('/workspaces/{workspaceId}/brands/{brandId}/profile/draft', path)),
      t('brands.profile.discarded'),
    )

  const conflict = failure instanceof ApiError && failure.code === 'brand.draft_conflict'
  const unconfirmed = draft?.unconfirmed_facts ?? 0
  const approveReason = formState.isDirty
    ? t('brands.profile.saveFirst')
    : unconfirmed > 0
      ? t('brands.profile.confirmFactsFirst', { count: unconfirmed })
      : undefined

  return (
    <form noValidate onSubmit={save} className="flex flex-col gap-5">
      <div className="sticky top-0 z-10 -mx-1 flex flex-wrap items-center gap-3 rounded-card border border-border bg-surface/95 p-3 backdrop-blur">
        <p className="min-w-0 flex-1 text-sm text-fg">
          {draft
            ? t('brands.profile.editingDraft', { version: draft.version })
            : brand.approved_profile
              ? t('brands.profile.viewingApproved', { version: brand.approved_profile.version })
              : t('brands.profile.noProfile')}
          {formState.isDirty && (
            <span className="ms-2 text-warning">{t('brands.profile.unsaved')}</span>
          )}
        </p>
        {editable && (
          <>
            {draft && !formState.isDirty && (
              <Button
                size="sm"
                variant="ghost"
                loading={busy === 'discard'}
                onClick={() => void discard()}
              >
                {t('brands.profile.discard')}
              </Button>
            )}
            <Button size="sm" type="submit" loading={busy === 'save'} disabled={!formState.isDirty}>
              {t('brands.profile.saveDraft')}
            </Button>
            {draft && (
              <Button
                size="sm"
                variant="primary"
                loading={busy === 'approve'}
                unavailableReason={approveReason}
                hintAlign="end"
                onClick={() => void approve()}
              >
                {t('brands.profile.approve')}
              </Button>
            )}
          </>
        )}
      </div>

      {conflict ? (
        <FormAlert message={t('brands.profile.conflict')} />
      ) : (
        <FormAlert
          error={
            failure instanceof ApiError && failure.code === 'validation_failed'
              ? undefined
              : failure
          }
          message={
            failure instanceof ApiError && failure.code === 'validation_failed'
              ? t('brands.profile.fixErrors')
              : undefined
          }
        />
      )}
      {unconfirmed > 0 && (
        <Notice tone="warning">
          {t('brands.profile.unconfirmedNotice', { count: unconfirmed })}
        </Notice>
      )}
      {!editable && (
        <Notice>
          {brand.status === 'archived'
            ? t('brands.profile.archivedReadOnly')
            : t('brands.profile.readOnly')}
        </Notice>
      )}

      <fieldset disabled={!editable} className="flex flex-col gap-5">
        <Card title={t('brands.profile.sections.identity')}>
          <div className="grid gap-4 md:grid-cols-3">
            {(['primary', 'secondary', 'accent'] as const).map((slot) => (
              <ColorField key={slot} slot={slot} control={control} register={register} />
            ))}
            <TextField label={t('brands.profile.fontHeading')} {...register('fonts.heading')} />
            <TextField label={t('brands.profile.fontBody')} {...register('fonts.body')} />
            <div className="hidden md:block" />
            <TextField
              label={t('brands.profile.locationCountry')}
              {...register('location.country')}
            />
            <TextField
              label={t('brands.profile.locationRegion')}
              {...register('location.region')}
            />
            <TextField label={t('brands.profile.locationCity')} {...register('location.city')} />
          </div>
        </Card>

        <Card title={t('brands.profile.sections.positioning')}>
          <div className="flex flex-col gap-4">
            <TextArea
              label={t('brands.profile.positioning')}
              hint={t('brands.profile.positioningHint')}
              {...register('positioning')}
            />
            <TextArea label={t('brands.profile.mission')} {...register('mission')} />
            <LinesField
              control={control}
              name="goals"
              label={t('brands.profile.goals')}
              disabled={!editable}
            />
            <TextArea
              label={t('brands.profile.audienceSummary')}
              {...register('audience_summary')}
            />
          </div>
        </Card>

        <Card title={t('brands.profile.sections.voice')}>
          <div className="grid gap-4 md:grid-cols-2">
            <LinesField
              control={control}
              name="voice.tone"
              label={t('brands.profile.tone')}
              hint={t('brands.profile.toneHint')}
              disabled={!editable}
            />
            <TextArea
              label={t('brands.profile.guidelines')}
              rows={5}
              {...register('voice.guidelines')}
            />
            <LinesField
              control={control}
              name="voice.preferred_terms"
              label={t('brands.profile.preferredTerms')}
              disabled={!editable}
            />
            <LinesField
              control={control}
              name="voice.avoided_terms"
              label={t('brands.profile.avoidedTerms')}
              disabled={!editable}
            />
            <LinesField
              control={control}
              name="voice.example_phrases"
              label={t('brands.profile.examplePhrases')}
              disabled={!editable}
            />
          </div>
        </Card>

        <AudiencesSection control={control} register={register} editable={editable} />
        <PillarsSection control={control} register={register} editable={editable} />
        <ProductsSection control={control} register={register} editable={editable} />
        <RulesSection control={control} register={register} editable={editable} />
        <CompetitorsSection control={control} register={register} editable={editable} />
      </fieldset>
    </form>
  )
}

type SectionProps = { control: Control<Form>; register: UseFormRegister<Form>; editable: boolean }

function ColorField({
  slot,
  control,
  register,
}: {
  slot: 'primary' | 'secondary' | 'accent'
  control: Control<Form>
  register: UseFormRegister<Form>
}) {
  const { t } = useTranslation()
  const val = useWatch({ control, name: `colors.${slot}` }) ?? ''
  const validHex = /^#[0-9a-fA-F]{6}$/.test(val)
  const labelKey =
    slot === 'primary'
      ? 'brands.profile.colorsPrimary'
      : slot === 'secondary'
        ? 'brands.profile.colorsSecondary'
        : 'brands.profile.colorsAccent'
  return (
    <div className="flex items-end gap-2">
      <span
        aria-hidden
        className="mb-1 size-9 shrink-0 rounded-control border border-border"
        style={{ backgroundColor: validHex ? val : 'transparent' }}
      />
      <div className="min-w-0 flex-1">
        <TextField
          label={t(labelKey)}
          hint={t('brands.profile.hexHint')}
          placeholder="#2563EB"
          {...register(`colors.${slot}`)}
        />
      </div>
    </div>
  )
}

function AudiencesSection({ control, register, editable }: SectionProps) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({ control, name: 'audiences' })
  return (
    <Card title={t('brands.profile.sections.audiences')}>
      <div className="flex flex-col gap-3">
        {fields.map((f, i) => (
          <RepeatRow
            key={f.id}
            legend={t('brands.profile.audienceN', { n: i + 1 })}
            onRemove={() => remove(i)}
            disabled={!editable}
          >
            <TextField label={t('brands.profile.name')} {...register(`audiences.${i}.name`)} />
            <TextArea
              label={t('brands.profile.descriptionLabel')}
              rows={2}
              {...register(`audiences.${i}.description`)}
            />
            <LinesField
              control={control}
              name={`audiences.${i}.needs`}
              label={t('brands.profile.needs')}
              disabled={!editable}
            />
          </RepeatRow>
        ))}
        <AddRowButton
          label={t('brands.profile.addAudience')}
          disabled={!editable}
          onClick={() => append({ name: '', description: '', needs: [] })}
        />
      </div>
    </Card>
  )
}

function PillarsSection({ control, register, editable }: SectionProps) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({ control, name: 'content_pillars' })
  return (
    <Card title={t('brands.profile.sections.pillars')}>
      <div className="flex flex-col gap-3">
        {fields.map((f, i) => (
          <RepeatRow
            key={f.id}
            legend={t('brands.profile.pillarN', { n: i + 1 })}
            onRemove={() => remove(i)}
            disabled={!editable}
          >
            <TextField
              label={t('brands.profile.name')}
              {...register(`content_pillars.${i}.name`)}
            />
            <TextArea
              label={t('brands.profile.descriptionLabel')}
              rows={2}
              {...register(`content_pillars.${i}.description`)}
            />
            <label className="flex items-center gap-2 text-sm text-fg">
              <input
                type="checkbox"
                className="size-4 accent-(--accent)"
                {...register(`content_pillars.${i}.enabled`)}
              />
              {t('brands.profile.pillarEnabled')}
            </label>
          </RepeatRow>
        ))}
        <AddRowButton
          label={t('brands.profile.addPillar')}
          disabled={!editable}
          onClick={() => append({ name: '', description: '', enabled: true })}
        />
      </div>
    </Card>
  )
}

function ProductsSection({ control, register, editable }: SectionProps) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({ control, name: 'products' })
  return (
    <Card title={t('brands.profile.sections.products')}>
      <p className="mb-3 text-sm text-fg-muted">{t('brands.profile.productsHint')}</p>
      <div className="flex flex-col gap-3">
        {fields.map((f, i) => (
          <RepeatRow
            key={f.id}
            legend={t('brands.profile.productN', { n: i + 1 })}
            onRemove={() => remove(i)}
            disabled={!editable}
          >
            <div className="grid gap-3 md:grid-cols-2">
              <TextField label={t('brands.profile.name')} {...register(`products.${i}.name`)} />
              <TextField
                label={t('brands.profile.url')}
                type="url"
                {...register(`products.${i}.url`)}
              />
            </div>
            <TextArea
              label={t('brands.profile.descriptionLabel')}
              rows={2}
              {...register(`products.${i}.description`)}
            />
            <ClaimsList
              productIndex={i}
              control={control}
              register={register}
              editable={editable}
            />
          </RepeatRow>
        ))}
        <AddRowButton
          label={t('brands.profile.addProduct')}
          disabled={!editable}
          onClick={() => append({ name: '', description: '', url: null, claims: [] })}
        />
      </div>
    </Card>
  )
}

function ClaimsList({
  productIndex,
  control,
  register,
  editable,
}: SectionProps & { productIndex: number }) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({
    control,
    name: `products.${productIndex}.claims`,
  })
  const sources = ['manual', 'website', 'document', 'ai'].map((value) => ({
    value,
    label: t(`brands.profile.source.${value as 'manual'}`),
  }))
  return (
    <div className="flex flex-col gap-3">
      <h4 className="text-sm font-medium text-fg">{t('brands.profile.claims')}</h4>
      {fields.map((f, j) => (
        <RepeatRow
          key={f.id}
          legend={t('brands.profile.claimN', { n: j + 1 })}
          onRemove={() => remove(j)}
          disabled={!editable}
        >
          <TextField
            label={t('brands.profile.claimText')}
            {...register(`products.${productIndex}.claims.${j}.text`)}
          />
          <div className="grid gap-3 md:grid-cols-2">
            <NativeSelect
              label={t('brands.profile.claimSource')}
              options={sources}
              {...register(`products.${productIndex}.claims.${j}.source`)}
            />
            <TextField
              label={t('brands.profile.sourceUrl')}
              type="url"
              {...register(`products.${productIndex}.claims.${j}.source_url`)}
            />
          </div>
          <TextArea
            label={t('brands.profile.evidence')}
            rows={2}
            hint={t('brands.profile.evidenceHint')}
            {...register(`products.${productIndex}.claims.${j}.evidence`)}
          />
          <label className="flex items-center gap-2 text-sm text-fg">
            <input
              type="checkbox"
              className="size-4 accent-(--accent)"
              {...register(`products.${productIndex}.claims.${j}.confirmed`)}
            />
            {t('brands.profile.confirmed')}
          </label>
        </RepeatRow>
      ))}
      <AddRowButton
        label={t('brands.profile.addClaim')}
        disabled={!editable}
        onClick={() =>
          append({ text: '', evidence: null, source: 'manual', source_url: null, confirmed: true })
        }
      />
    </div>
  )
}

function RulesSection({ control, register, editable }: SectionProps) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({ control, name: 'rules' })
  const types = [
    'prohibited_claim',
    'prohibited_topic',
    'required_disclosure',
    'legal_language',
    'other',
  ].map((value) => ({ value, label: t(`brands.profile.ruleType.${value as 'other'}`) }))
  const severities = [
    { value: 'block', label: t('brands.profile.severity.block') },
    { value: 'warn', label: t('brands.profile.severity.warn') },
  ]
  return (
    <Card title={t('brands.profile.sections.rules')}>
      <p className="mb-3 text-sm text-fg-muted">{t('brands.profile.rulesHint')}</p>
      <div className="flex flex-col gap-3">
        {fields.map((f, i) => (
          <RepeatRow
            key={f.id}
            legend={t('brands.profile.ruleN', { n: i + 1 })}
            onRemove={() => remove(i)}
            disabled={!editable}
          >
            <div className="grid gap-3 md:grid-cols-2">
              <NativeSelect
                label={t('brands.profile.ruleTypeLabel')}
                options={types}
                {...register(`rules.${i}.type`)}
              />
              <NativeSelect
                label={t('brands.profile.severityLabel')}
                options={severities}
                {...register(`rules.${i}.severity`)}
              />
            </div>
            <TextArea
              label={t('brands.profile.ruleText')}
              rows={2}
              {...register(`rules.${i}.text`)}
            />
          </RepeatRow>
        ))}
        <AddRowButton
          label={t('brands.profile.addRule')}
          disabled={!editable}
          onClick={() => append({ type: 'prohibited_claim', text: '', severity: 'block' })}
        />
      </div>
    </Card>
  )
}

function CompetitorsSection({ control, register, editable }: SectionProps) {
  const { t } = useTranslation()
  const { fields, append, remove } = useFieldArray({ control, name: 'competitors' })
  return (
    <Card title={t('brands.profile.sections.competitors')}>
      <div className="flex flex-col gap-3">
        {fields.map((f, i) => (
          <RepeatRow
            key={f.id}
            legend={t('brands.profile.competitorN', { n: i + 1 })}
            onRemove={() => remove(i)}
            disabled={!editable}
          >
            <div className="grid gap-3 md:grid-cols-2">
              <TextField label={t('brands.profile.name')} {...register(`competitors.${i}.name`)} />
              <TextField
                label={t('brands.profile.url')}
                type="url"
                {...register(`competitors.${i}.url`)}
              />
            </div>
            <TextArea
              label={t('brands.profile.notes')}
              rows={2}
              {...register(`competitors.${i}.notes`)}
            />
          </RepeatRow>
        ))}
        <AddRowButton
          label={t('brands.profile.addCompetitor')}
          disabled={!editable}
          onClick={() => append({ name: '', url: null, notes: '' })}
        />
      </div>
    </Card>
  )
}

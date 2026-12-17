import { ArrowDown, ArrowUp, Plus, Trash2, X } from 'lucide-react'
import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { LoadingState } from '../../components/states/LoadingState.tsx'
import { Button } from '../../components/ui/Button.tsx'
import { Card } from '../../components/ui/Card.tsx'
import { Dialog } from '../../components/ui/Dialog.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { cn } from '../../lib/cn.ts'
import { useMediaList } from '../media/mediaApi.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import {
  blankSection,
  SECTION_TYPES,
  usePageDetail,
  usePreview,
  useSiteAction,
  type Section,
  type SectionType,
  type Seo,
  type SiteDetail,
  type SitePage,
  type SitePageDetail,
} from './webApi.ts'

/** Edits one page; every save is a new revision, and only approved revisions are published. */
export function PageEditor({ site, page }: { site: SiteDetail; page: SitePage }) {
  const { active } = useWorkspace()
  const detail = usePageDetail(active.id, site.id, page.id)
  if (!detail.data) return detail.isPending ? <LoadingState /> : <FormAlert error={detail.error} />

  // Re-mount the form when a new revision arrives, so it starts from what was saved.
  return (
    <EditorForm
      key={`${detail.data.revision?.id ?? 'new'}-${detail.data.path}`}
      site={site}
      page={detail.data}
    />
  )
}

function EditorForm({ site, page }: { site: SiteDetail; page: SitePageDetail }) {
  const { t, i18n } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const [title, setTitle] = useState(page.revision?.title ?? page.title)
  const [path, setPath] = useState(page.path)
  const [inNav, setInNav] = useState(page.in_nav)
  const [sections, setSections] = useState<Section[]>(page.revision?.sections ?? [])
  const [seo, setSeo] = useState<Seo>(page.revision?.seo ?? {})
  const [note, setNote] = useState('')
  const [adding, setAdding] = useState<SectionType>('text')
  const [reviewing, setReviewing] = useState(false)
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const edit = can('website.edit')
  const ref = { params: { path: { workspaceId: active.id, projectId: site.id, pageId: page.id } } }

  const save = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}', {
          ...ref,
          body: { title, path, in_nav: inNav, sections, seo, note: note || null },
        }),
      ),
    )
  }
  const setSection = (i: number, s: Section) =>
    setSections(sections.map((x, j) => (j === i ? s : x)))
  const moveSection = (i: number, by: number) => {
    const next = [...sections]
    const [s] = next.splice(i, 1)
    if (s) next.splice(i + by, 0, s)
    setSections(next)
  }

  return (
    <div className="flex min-w-0 flex-col gap-5">
      {page.status === 'changes_requested' && page.review_note && (
        <Notice tone="warning">
          {t('site.editor.changesRequested', {
            note: page.review_note,
            name: page.reviewed_by ?? '',
          })}
        </Notice>
      )}
      {page.status === 'in_review' && <Notice>{t('site.editor.inReview')}</Notice>}
      {page.unapproved_changes && page.approved_revision_id && (
        <Notice>{t('site.editor.unapprovedChanges')}</Notice>
      )}
      <form noValidate onSubmit={save} className="flex flex-col gap-5">
        <fieldset disabled={!edit} className="grid gap-3 sm:grid-cols-[minmax(0,1fr)_14rem]">
          <TextField
            label={t('site.pages.title')}
            value={title}
            maxLength={120}
            onChange={(e) => setTitle(e.target.value)}
            error={errors.title?.[0]}
          />
          <TextField
            label={t('site.pages.path')}
            value={path}
            onChange={(e) => setPath(e.target.value)}
            error={errors.path?.[0]}
          />
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={inNav} onChange={(e) => setInNav(e.target.checked)} />
            {t('site.editor.inNav')}
          </label>
        </fieldset>

        <section aria-labelledby="sections-heading" className="flex flex-col gap-3">
          <h2 id="sections-heading" className="text-sm font-semibold">
            {t('site.editor.sections')}
          </h2>
          {errors.sections && <p className="text-sm text-danger">{errors.sections[0]}</p>}
          {sections.length === 0 && (
            <p className="text-sm text-fg-muted">{t('site.editor.noSections')}</p>
          )}
          {sections.map((s, i) => (
            <SectionEditor
              key={i}
              index={i}
              section={s}
              site={site}
              errors={errors}
              disabled={!edit}
              onChange={(next) => setSection(i, next)}
              onMove={(by) => moveSection(i, by)}
              onRemove={() => setSections(sections.filter((_, j) => j !== i))}
              last={i === sections.length - 1}
            />
          ))}
          {edit && (
            <div className="flex flex-wrap items-end gap-2">
              <div className="w-48">
                <NativeSelect
                  label={t('site.editor.sectionType')}
                  value={adding}
                  onChange={(e) => setAdding(e.target.value as SectionType)}
                  options={SECTION_TYPES.map((k) => ({ value: k, label: t(`site.sections.${k}`) }))}
                />
              </div>
              <Button
                size="sm"
                icon={<Plus aria-hidden className="size-4" />}
                onClick={() => setSections([...sections, blankSection(adding)])}
              >
                {t('site.editor.addSection')}
              </Button>
            </div>
          )}
        </section>

        <fieldset
          disabled={!edit}
          className="flex flex-col gap-3 rounded-control border border-border p-3"
        >
          <legend className="px-1 text-sm font-semibold">{t('site.editor.search')}</legend>
          <TextField
            label={t('site.editor.seoTitle')}
            hint={t('site.editor.seoTitleHint', { count: (seo.title ?? '').length })}
            value={seo.title ?? ''}
            onChange={(e) => setSeo({ ...seo, title: e.target.value })}
            error={errors['seo.title']?.[0]}
          />
          <TextArea
            label={t('site.editor.seoDescription')}
            hint={t('site.editor.seoDescriptionHint', { count: (seo.description ?? '').length })}
            rows={2}
            value={seo.description ?? ''}
            onChange={(e) => setSeo({ ...seo, description: e.target.value })}
            error={errors['seo.description']?.[0]}
          />
          <TextField
            label={t('site.editor.canonical')}
            hint={t('site.editor.canonicalHint')}
            value={seo.canonical ?? ''}
            onChange={(e) => setSeo({ ...seo, canonical: e.target.value })}
            error={errors['seo.canonical']?.[0]}
          />
          <label className="flex items-center gap-2 text-sm">
            <input
              type="checkbox"
              checked={seo.noindex ?? false}
              onChange={(e) => setSeo({ ...seo, noindex: e.target.checked })}
            />
            {t('site.editor.noindex')}
          </label>
        </fieldset>

        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        {edit && (
          <div className="flex flex-wrap items-end gap-2">
            <div className="w-64">
              <TextField
                label={t('site.editor.note')}
                value={note}
                maxLength={255}
                onChange={(e) => setNote(e.target.value)}
              />
            </div>
            <Button type="submit" variant="primary" loading={action.isPending}>
              {t('site.editor.save')}
            </Button>
          </div>
        )}
      </form>

      <div className="flex flex-wrap gap-2 border-t border-border pt-4">
        {edit && page.unapproved_changes && page.status !== 'in_review' && (
          <Button
            onClick={() =>
              action.mutate(async () =>
                unwrap(
                  await api.POST(
                    '/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}/submit',
                    ref,
                  ),
                ),
              )
            }
          >
            {t('site.editor.submit')}
          </Button>
        )}
        {can('website.publish') && page.unapproved_changes && (
          <>
            <Button
              variant="primary"
              onClick={() =>
                action.mutate(async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}/review',
                      { ...ref, body: { decision: 'approve' } },
                    ),
                  ),
                )
              }
            >
              {t('site.editor.approve')}
            </Button>
            <Button onClick={() => setReviewing(true)}>{t('site.editor.requestChanges')}</Button>
          </>
        )}
        {edit && (
          <Button
            variant="ghost"
            icon={<Trash2 aria-hidden className="size-4" />}
            className="ms-auto"
            onClick={() =>
              window.confirm(t('site.editor.deleteConfirm', { title: page.title })) &&
              action.mutate(async () =>
                unwrap(
                  await api.DELETE(
                    '/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}',
                    ref,
                  ),
                ),
              )
            }
          >
            {t('site.editor.delete')}
          </Button>
        )}
      </div>

      <Preview site={site} page={page} />

      <Card title={t('site.editor.history')}>
        <ol className="flex flex-col gap-2 text-sm">
          {page.revisions.map((r) => (
            <li key={r.id} className="flex flex-wrap items-center justify-between gap-2">
              <span>
                <span className="font-medium">
                  {t('site.editor.revision', { number: r.number })}
                </span>
                {r.id === page.approved_revision_id && (
                  <span className="text-success"> · {t('site.editor.approved')}</span>
                )}
                <span className="text-fg-muted">
                  {' · '}
                  {new Date(r.created_at).toLocaleString(i18n.language, {
                    dateStyle: 'medium',
                    timeStyle: 'short',
                  })}
                  {r.created_by ? ` · ${r.created_by}` : ''}
                  {r.note ? ` · ${r.note}` : ''}
                </span>
              </span>
              {edit && r.id !== page.current_revision_id && (
                <Button
                  size="sm"
                  variant="ghost"
                  onClick={() =>
                    action.mutate(async () =>
                      unwrap(
                        await api.POST(
                          '/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}/revisions/{revisionId}/restore',
                          {
                            params: {
                              path: {
                                workspaceId: active.id,
                                projectId: site.id,
                                pageId: page.id,
                                revisionId: r.id,
                              },
                            },
                          },
                        ),
                      ),
                    )
                  }
                >
                  {t('site.editor.restore')}
                </Button>
              )}
            </li>
          ))}
        </ol>
      </Card>
      {reviewing && <RequestChanges site={site} page={page} onClose={() => setReviewing(false)} />}
    </div>
  )
}

function SectionEditor({
  index,
  section: s,
  site,
  errors,
  disabled,
  onChange,
  onMove,
  onRemove,
  last,
}: {
  index: number
  section: Section
  site: SiteDetail
  errors: Record<string, string[]>
  disabled: boolean
  onChange: (s: Section) => void
  onMove: (by: number) => void
  onRemove: () => void
  last: boolean
}) {
  const { t } = useTranslation()
  const at = `sections.${index}`
  const err = (k: string) => errors[`${at}.${k}`]?.[0]
  const field = (
    k:
      | 'heading'
      | 'subheading'
      | 'cta_label'
      | 'cta_href'
      | 'caption'
      | 'button_label'
      | 'button_href',
    label: string,
    hint?: string,
  ) => (
    <TextField
      label={label}
      hint={hint}
      value={s[k] ?? ''}
      onChange={(e) => onChange({ ...s, [k]: e.target.value })}
      error={err(k)}
    />
  )
  const items = s.items ?? []
  const itemKeys =
    s.type === 'faq' ? (['question', 'answer'] as const) : (['title', 'body'] as const)
  const name = t(`site.sections.${s.type}`)

  return (
    <fieldset
      disabled={disabled}
      className="flex flex-col gap-3 rounded-control border border-border p-3"
    >
      <legend className="sr-only">
        {t('site.editor.sectionLegend', { number: index + 1, type: name })}
      </legend>
      <div className="flex items-center justify-between gap-2">
        <p className="text-sm font-medium">
          {index + 1}. {name}
        </p>
        {!disabled && (
          <span className="flex gap-1">
            <IconButton
              size="sm"
              label={t('site.editor.moveUp', { number: index + 1 })}
              icon={<ArrowUp aria-hidden className="size-4" />}
              disabled={index === 0}
              onClick={() => onMove(-1)}
            />
            <IconButton
              size="sm"
              label={t('site.editor.moveDown', { number: index + 1 })}
              icon={<ArrowDown aria-hidden className="size-4" />}
              disabled={last}
              onClick={() => onMove(1)}
            />
            <IconButton
              size="sm"
              label={t('site.editor.removeSection', { number: index + 1 })}
              icon={<X aria-hidden className="size-4" />}
              onClick={onRemove}
            />
          </span>
        )}
      </div>
      {errors[at] && <p className="text-sm text-danger">{errors[at][0]}</p>}
      {s.type !== 'image' && field('heading', t('site.editor.heading'))}
      {s.type === 'hero' && (
        <>
          <TextArea
            label={t('site.editor.subheading')}
            rows={2}
            value={s.subheading ?? ''}
            onChange={(e) => onChange({ ...s, subheading: e.target.value })}
            error={err('subheading')}
          />
          <div className="grid gap-3 sm:grid-cols-2">
            {field('cta_label', t('site.editor.buttonLabel'))}
            {field('cta_href', t('site.editor.buttonLink'), t('site.editor.linkHint'))}
          </div>
          <ImagePicker
            value={s.image_id ?? null}
            onChange={(id) => onChange({ ...s, image_id: id })}
            error={err('image_id')}
            optional
          />
        </>
      )}
      {s.type === 'text' && (
        <TextArea
          label={t('site.editor.body')}
          hint={t('site.editor.bodyHint')}
          rows={6}
          value={s.body ?? ''}
          onChange={(e) => onChange({ ...s, body: e.target.value })}
          error={err('body')}
        />
      )}
      {s.type === 'image' && (
        <>
          <ImagePicker
            value={s.image_id ?? null}
            onChange={(id) => onChange({ ...s, image_id: id })}
            error={err('image_id')}
          />
          {field('caption', t('site.editor.caption'))}
        </>
      )}
      {s.type === 'cta' && (
        <>
          <TextArea
            label={t('site.editor.body')}
            rows={2}
            value={s.body ?? ''}
            onChange={(e) => onChange({ ...s, body: e.target.value })}
            error={err('body')}
          />
          <div className="grid gap-3 sm:grid-cols-2">
            {field('button_label', t('site.editor.buttonLabel'))}
            {field('button_href', t('site.editor.buttonLink'), t('site.editor.linkHint'))}
          </div>
        </>
      )}
      {s.type === 'form' && (
        <NativeSelect
          label={t('site.editor.form')}
          value={s.form_id ?? ''}
          onChange={(e) => onChange({ ...s, form_id: e.target.value || null })}
          options={[
            {
              value: '',
              label: site.forms.length ? t('site.editor.chooseForm') : t('site.editor.noForms'),
            },
            ...site.forms.map((f) => ({ value: f.id, label: f.name })),
          ]}
          error={err('form_id')}
        />
      )}
      {(s.type === 'features' || s.type === 'faq') && (
        <div className="flex flex-col gap-2">
          {errors[`${at}.items`] && (
            <p className="text-sm text-danger">{errors[`${at}.items`]?.[0]}</p>
          )}
          {items.map((item, j) => (
            <div
              key={j}
              className="grid items-start gap-2 sm:grid-cols-[minmax(0,1fr)_minmax(0,1.5fr)_auto]"
            >
              <TextField
                label={t(`site.editor.items.${itemKeys[0]}`, { number: j + 1 })}
                value={item[itemKeys[0]] ?? ''}
                onChange={(e) =>
                  onChange({
                    ...s,
                    items: items.map((x, k) =>
                      k === j ? { ...x, [itemKeys[0]]: e.target.value } : x,
                    ),
                  })
                }
                error={err(`items.${j}.${itemKeys[0]}`)}
              />
              <TextArea
                label={t(`site.editor.items.${itemKeys[1]}`, { number: j + 1 })}
                rows={2}
                value={item[itemKeys[1]] ?? ''}
                onChange={(e) =>
                  onChange({
                    ...s,
                    items: items.map((x, k) =>
                      k === j ? { ...x, [itemKeys[1]]: e.target.value } : x,
                    ),
                  })
                }
                error={err(`items.${j}.${itemKeys[1]}`)}
              />
              {!disabled && (
                <IconButton
                  className="mt-6"
                  label={t('site.editor.removeItem', { number: j + 1 })}
                  icon={<X aria-hidden className="size-4" />}
                  disabled={items.length === 1}
                  onClick={() => onChange({ ...s, items: items.filter((_, k) => k !== j) })}
                />
              )}
            </div>
          ))}
          {!disabled && (
            <div>
              <Button
                size="sm"
                variant="ghost"
                icon={<Plus aria-hidden className="size-4" />}
                onClick={() =>
                  onChange({ ...s, items: [...items, { [itemKeys[0]]: '', [itemKeys[1]]: '' }] })
                }
              >
                {t('site.editor.addItem')}
              </Button>
            </div>
          )}
        </div>
      )}
    </fieldset>
  )
}

/** Library images only; alt text and rights are managed in the Content Library. */
function ImagePicker({
  value,
  onChange,
  error,
  optional = false,
}: {
  value: string | null
  onChange: (id: string | null) => void
  error?: string
  optional?: boolean
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const media = useMediaList(active.id, null)
  const images = (media.data?.pages.flatMap((p) => p.data) ?? []).filter(
    (a) => a.status === 'ready' && (a.mime_type ?? '').startsWith('image/'),
  )
  const chosen = images.find((a) => a.id === value)
  return (
    <div className="flex items-end gap-3">
      <div className="min-w-0 flex-1">
        <NativeSelect
          label={optional ? t('site.editor.imageOptional') : t('site.editor.image')}
          value={value ?? ''}
          onChange={(e) => onChange(e.target.value || null)}
          options={[
            {
              value: '',
              label: images.length ? t('site.editor.chooseImage') : t('site.editor.noImages'),
            },
            ...images.map((a) => ({
              value: a.id,
              label: a.alt_text
                ? `${a.filename} · ${a.alt_text}`
                : `${a.filename} · ${t('site.editor.noAlt')}`,
            })),
          ]}
          error={error}
        />
      </div>
      {chosen?.urls.thumbnail && (
        <img src={chosen.urls.thumbnail} alt="" className="size-12 rounded-control object-cover" />
      )}
    </div>
  )
}

const WIDTHS = { desktop: '100%', tablet: '768px', mobile: '375px' } as const

/** A sandboxed, script-free render of the page at three widths. */
function Preview({ site, page }: { site: SiteDetail; page: SitePageDetail }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const [width, setWidth] = useState<keyof typeof WIDTHS>('desktop')
  const [which, setWhich] = useState<'current' | 'approved'>('current')
  const revision =
    which === 'approved' ? (page.approved_revision_id ?? '') : (page.revision?.id ?? '')
  const html = usePreview(active.id, site.id, page.id, revision)
  return (
    <Card
      title={t('site.preview.title')}
      actions={
        <span className="flex flex-wrap gap-1" role="group" aria-label={t('site.preview.width')}>
          {(Object.keys(WIDTHS) as (keyof typeof WIDTHS)[]).map((w) => (
            <Button
              key={w}
              size="sm"
              variant={width === w ? 'secondary' : 'ghost'}
              aria-pressed={width === w}
              onClick={() => setWidth(w)}
            >
              {t(`site.preview.${w}`)}
            </Button>
          ))}
          {page.approved_revision_id && page.unapproved_changes && (
            <Button
              size="sm"
              variant="ghost"
              aria-pressed={which === 'approved'}
              onClick={() => setWhich(which === 'approved' ? 'current' : 'approved')}
            >
              {which === 'approved' ? t('site.preview.showDraft') : t('site.preview.showApproved')}
            </Button>
          )}
        </span>
      }
    >
      {html.data === undefined ? (
        <LoadingState />
      ) : (
        <div className="overflow-x-auto rounded-control border border-border bg-surface-muted p-2">
          <iframe
            title={t('site.preview.frame', { title: page.title })}
            sandbox=""
            srcDoc={html.data}
            className={cn('mx-auto block h-[32rem] rounded-control border-0 bg-white')}
            style={{ width: WIDTHS[width], maxWidth: '100%' }}
          />
        </div>
      )}
    </Card>
  )
}

function RequestChanges({
  site,
  page,
  onClose,
}: {
  site: SiteDetail
  page: SitePageDetail
  onClose: () => void
}) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const action = useSiteAction(active.id)
  const [note, setNote] = useState('')
  return (
    <Dialog
      open
      onOpenChange={(o) => !o && onClose()}
      title={t('site.editor.requestChangesTitle', { title: page.title })}
      footer={
        <>
          <Button variant="ghost" onClick={onClose}>
            {t('common.cancel')}
          </Button>
          <Button
            variant="primary"
            loading={action.isPending}
            unavailableReason={note.trim() === '' ? t('site.editor.noteFirst') : undefined}
            onClick={() =>
              action.mutate(
                async () =>
                  unwrap(
                    await api.POST(
                      '/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}/review',
                      {
                        params: {
                          path: { workspaceId: active.id, projectId: site.id, pageId: page.id },
                        },
                        body: { decision: 'request_changes', note },
                      },
                    ),
                  ),
                { onSuccess: onClose },
              )
            }
          >
            {t('site.editor.sendRequest')}
          </Button>
        </>
      }
    >
      <TextArea
        label={t('site.editor.whatToChange')}
        rows={4}
        maxLength={1000}
        value={note}
        onChange={(e) => setNote(e.target.value)}
      />
      <FormAlert error={action.error} />
    </Dialog>
  )
}

import { useState, type FormEvent } from 'react'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { FormAlert } from '../../components/ui/FormAlert.tsx'
import { NativeSelect } from '../../components/ui/NativeSelect.tsx'
import { Notice } from '../../components/ui/Notice.tsx'
import { StatusBadge } from '../../components/ui/StatusBadge.tsx'
import { TextField } from '../../components/ui/TextField.tsx'
import { api, ApiError, unwrap } from '../../lib/api.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { contrast, useSiteAction, type SiteDetail, type Theme } from './webApi.ts'

const COLOURS = ['primary', 'accent', 'background', 'text'] as const
const FONTS = ['sans', 'serif', 'rounded', 'mono'] as const

const valid = (hex: string) => /^#[0-9a-fA-F]{6}$/.test(hex)

/** Design tokens for the whole site: colours, fonts, corners and width, checked for contrast. */
export function SiteDesign({ site }: { site: SiteDetail }) {
  const { t } = useTranslation()
  const { active, can } = useWorkspace()
  const action = useSiteAction(active.id)
  const [theme, setTheme] = useState<Theme>(site.theme)
  const errors = action.error instanceof ApiError ? action.error.fieldErrors : {}
  const edit = can('website.edit')
  const textRatio =
    valid(theme.text) && valid(theme.background) ? contrast(theme.text, theme.background) : 0
  const buttonRatio = valid(theme.primary)
    ? Math.max(contrast(theme.primary, '#FFFFFF'), contrast(theme.primary, '#111111'))
    : 0
  const save = (e: FormEvent) => {
    e.preventDefault()
    action.mutate(async () =>
      unwrap(
        await api.PATCH('/workspaces/{workspaceId}/websites/{projectId}', {
          params: { path: { workspaceId: active.id, projectId: site.id } },
          body: { theme },
        }),
      ),
    )
  }

  return (
    <form noValidate onSubmit={save} className="grid gap-5 lg:grid-cols-[minmax(0,1fr)_20rem]">
      <fieldset disabled={!edit} className="flex flex-col gap-4">
        <legend className="sr-only">{t('site.tabs.design')}</legend>
        <div className="grid gap-3 sm:grid-cols-2">
          {COLOURS.map((k) => (
            <div key={k} className="flex items-end gap-2">
              <input
                type="color"
                aria-label={t('site.design.pick', { name: t(`site.design.${k}`) })}
                value={valid(theme[k]) ? theme[k] : '#000000'}
                onChange={(e) => setTheme({ ...theme, [k]: e.target.value.toUpperCase() })}
                className="h-10 w-12 cursor-pointer rounded-control border border-border bg-surface"
              />
              <div className="flex-1">
                <TextField
                  label={t(`site.design.${k}`)}
                  value={theme[k]}
                  onChange={(e) => setTheme({ ...theme, [k]: e.target.value })}
                  error={errors[`theme.${k}`]?.[0]}
                />
              </div>
            </div>
          ))}
        </div>
        <div className="grid gap-3 sm:grid-cols-2">
          <NativeSelect
            label={t('site.design.fontHeading')}
            value={theme.font_heading}
            onChange={(e) =>
              setTheme({ ...theme, font_heading: e.target.value as Theme['font_heading'] })
            }
            options={FONTS.map((k) => ({ value: k, label: t(`site.design.fonts.${k}`) }))}
          />
          <NativeSelect
            label={t('site.design.fontBody')}
            value={theme.font_body}
            onChange={(e) =>
              setTheme({ ...theme, font_body: e.target.value as Theme['font_body'] })
            }
            options={FONTS.map((k) => ({ value: k, label: t(`site.design.fonts.${k}`) }))}
          />
          <NativeSelect
            label={t('site.design.radius')}
            value={theme.radius}
            onChange={(e) => setTheme({ ...theme, radius: e.target.value as Theme['radius'] })}
            options={(['none', 'small', 'large'] as const).map((k) => ({
              value: k,
              label: t(`site.design.radii.${k}`),
            }))}
          />
          <NativeSelect
            label={t('site.design.width')}
            value={theme.width}
            onChange={(e) => setTheme({ ...theme, width: e.target.value as Theme['width'] })}
            options={(['narrow', 'normal', 'wide'] as const).map((k) => ({
              value: k,
              label: t(`site.design.widths.${k}`),
            }))}
          />
        </div>
        <p className="text-sm text-fg-muted">{t('site.design.fontsNote')}</p>
        {Object.keys(errors).length === 0 && <FormAlert error={action.error} />}
        {action.isSuccess && <Notice tone="success">{t('site.saved')}</Notice>}
        {edit && (
          <div>
            <Button type="submit" variant="primary" loading={action.isPending}>
              {t('site.design.save')}
            </Button>
          </div>
        )}
      </fieldset>
      <div className="flex flex-col gap-3">
        <div
          className="rounded-card border border-border p-4"
          style={{
            background: valid(theme.background) ? theme.background : undefined,
            color: valid(theme.text) ? theme.text : undefined,
          }}
        >
          <p className="text-lg font-semibold">{site.name}</p>
          <p className="mb-3 text-sm">{t('site.design.sample')}</p>
          <span
            className="inline-block rounded-control px-3 py-1.5 text-sm font-semibold"
            style={{
              background: valid(theme.primary) ? theme.primary : undefined,
              color:
                valid(theme.primary) &&
                contrast(theme.primary, '#FFFFFF') >= contrast(theme.primary, '#111111')
                  ? '#FFFFFF'
                  : '#111111',
            }}
          >
            {t('site.design.button')}
          </span>
        </div>
        <Ratio label={t('site.design.textContrast')} ratio={textRatio} />
        <Ratio label={t('site.design.buttonContrast')} ratio={buttonRatio} />
      </div>
    </form>
  )
}

function Ratio({ label, ratio }: { label: string; ratio: number }) {
  const { t } = useTranslation()
  const ok = ratio >= 4.5
  return (
    <p className="flex items-center justify-between gap-2 text-sm">
      <span>{label}</span>
      <StatusBadge tone={ok ? 'success' : 'danger'}>
        {t(ok ? 'site.design.passes' : 'site.design.fails', { ratio: ratio.toFixed(1) })}
      </StatusBadge>
    </p>
  )
}

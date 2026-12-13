import { Plus, Trash2 } from 'lucide-react'
import type { ReactNode } from 'react'
import { Controller, type Control, type FieldValues, type Path } from 'react-hook-form'
import { useTranslation } from 'react-i18next'
import { Button } from '../../components/ui/Button.tsx'
import { IconButton } from '../../components/ui/IconButton.tsx'
import { TextArea } from '../../components/ui/TextArea.tsx'

/** A list of short strings edited as one item per line. */
export function LinesField<T extends FieldValues>({
  control,
  name,
  label,
  hint,
  disabled,
}: {
  control: Control<T>
  name: Path<T>
  label: string
  hint?: string
  disabled?: boolean
}) {
  const { t } = useTranslation()
  return (
    <Controller
      control={control}
      name={name}
      render={({ field }) => (
        <TextArea
          label={label}
          hint={hint ?? t('brands.profile.onePerLine')}
          disabled={disabled}
          value={((field.value as string[] | undefined) ?? []).join('\n')}
          onChange={(e) =>
            field.onChange(
              e.target.value
                .split('\n')
                .map((line) => line.trimStart())
                .filter((line, i, all) => line !== '' || i === all.length - 1),
            )
          }
          onBlur={() => {
            field.onChange(
              ((field.value as string[] | undefined) ?? []).map((v) => v.trim()).filter(Boolean),
            )
            field.onBlur()
          }}
        />
      )}
    />
  )
}

/** One removable row in a repeatable group (audiences, products, rules...). */
export function RepeatRow({
  legend,
  onRemove,
  children,
  disabled,
}: {
  legend: string
  onRemove: () => void
  children: ReactNode
  disabled?: boolean
}) {
  const { t } = useTranslation()
  return (
    <fieldset className="relative flex flex-col gap-3 rounded-control border border-border p-4">
      <legend className="px-1 text-sm font-medium text-fg">{legend}</legend>
      {!disabled && (
        <div className="absolute end-2 top-2">
          <IconButton
            size="sm"
            label={t('brands.profile.remove', { item: legend })}
            icon={<Trash2 aria-hidden className="size-4" />}
            onClick={onRemove}
          />
        </div>
      )}
      {children}
    </fieldset>
  )
}

export function AddRowButton({
  label,
  onClick,
  disabled,
}: {
  label: string
  onClick: () => void
  disabled?: boolean
}) {
  if (disabled) return null
  return (
    <div>
      <Button size="sm" icon={<Plus aria-hidden className="size-4" />} onClick={onClick}>
        {label}
      </Button>
    </div>
  )
}

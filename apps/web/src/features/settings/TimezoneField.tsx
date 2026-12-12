import { forwardRef, useId, type InputHTMLAttributes } from 'react'
import { useTranslation } from 'react-i18next'
import { TextField } from '../../components/ui/TextField.tsx'

const zones: string[] = (() => {
  try {
    return Intl.supportedValuesOf('timeZone')
  } catch {
    return ['UTC']
  }
})()

/** IANA time-zone input with browser suggestions; the API validates the final value. */
export const TimezoneField = forwardRef<
  HTMLInputElement,
  Omit<InputHTMLAttributes<HTMLInputElement>, 'id'> & { error?: string }
>(function TimezoneField({ error, ...rest }, ref) {
  const { t } = useTranslation()
  const listId = useId()
  return (
    <>
      <TextField
        ref={ref}
        label={t('settings.timezone')}
        list={listId}
        autoComplete="off"
        hint={t('settings.timezoneHint')}
        error={error}
        {...rest}
      />
      <datalist id={listId}>
        {zones.map((zone) => (
          <option key={zone} value={zone}>
            {zone}
          </option>
        ))}
      </datalist>
    </>
  )
})

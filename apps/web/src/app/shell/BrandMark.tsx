import { useTranslation } from 'react-i18next'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'
import { useTheme } from '../theme/useTheme.ts'

/**
 * The product mark in the sidebar: real AutoCanvas brand SVGs (symbol / horizontal wordmark),
 * or a white-label brand (the workspace's own, or its agency's for a client workspace).
 */
export function BrandMark({ expanded }: { expanded: boolean }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const { resolved } = useTheme()
  const brand = active.branding
  const name = brand?.name ?? t('app.name')

  if (brand?.logo_url) {
    return (
      <div className="flex min-w-0 items-center gap-2.5">
        <img src={brand.logo_url} alt="" className="size-7 shrink-0 rounded-lg object-cover" />
        {expanded && <span className="truncate font-semibold tracking-tight">{name}</span>}
      </div>
    )
  }

  if (brand?.name) {
    return (
      <div className="flex min-w-0 items-center gap-2.5">
        <span
          aria-hidden
          className="flex size-7 shrink-0 items-center justify-center rounded-lg bg-accent text-sm font-bold text-accent-contrast"
        >
          {name.charAt(0).toUpperCase()}
        </span>
        {expanded && <span className="truncate font-semibold tracking-tight">{name}</span>}
      </div>
    )
  }

  const suffix = resolved === 'dark' ? 'dark' : 'light'
  return expanded ? (
    <img
      src={`/brand/logo-horizontal-${suffix}.svg`}
      alt={t('app.name')}
      className="h-7 w-auto select-none"
      width={154}
      height={28}
    />
  ) : (
    <img
      src={`/brand/symbol-${suffix}.svg`}
      alt={t('app.name')}
      className="size-7 select-none"
      width={28}
      height={28}
    />
  )
}

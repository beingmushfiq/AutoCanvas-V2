import { useTranslation } from 'react-i18next'
import { useWorkspace } from '../../features/workspaces/workspaceStore.ts'

/**
 * The product mark in the sidebar: AutoCanvas, or a white-label brand (the workspace's own, or its
 * agency's for a client workspace).
 */
export function BrandMark({ expanded }: { expanded: boolean }) {
  const { t } = useTranslation()
  const { active } = useWorkspace()
  const brand = active.branding
  const name = brand?.name ?? t('app.name')

  return (
    <>
      {brand?.logo_url ? (
        <img src={brand.logo_url} alt="" className="size-7 rounded-lg object-cover" />
      ) : (
        <span
          aria-hidden
          className="flex size-7 items-center justify-center rounded-lg bg-accent text-sm font-bold text-accent-contrast"
        >
          {name.charAt(0).toUpperCase()}
        </span>
      )}
      {expanded && <span className="truncate font-semibold">{name}</span>}
    </>
  )
}

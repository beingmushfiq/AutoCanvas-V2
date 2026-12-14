import { useCallback, useMemo, useState, type ReactNode } from 'react'
import { readStored, writeStored } from '../../lib/storage.ts'
import { useWorkspace } from '../workspaces/workspaceStore.ts'
import { ActiveBrandContext, activeBrandKey } from './activeBrand.ts'
import { useBrands } from './brandsApi.ts'

/**
 * The brand the user is working on, per workspace (Design.md §3: brand context stays visible).
 * Remembered locally; the API never trusts it for authorization.
 */
export function ActiveBrandProvider({ children }: { children: ReactNode }) {
  const { active: workspace } = useWorkspace()
  const brands = useBrands(workspace.id)
  const [selection, setSelection] = useState<Record<string, string | null>>({})

  const stored =
    selection[workspace.id] !== undefined
      ? selection[workspace.id]
      : readStored(activeBrandKey(workspace.id))

  const setActive = useCallback(
    (brandId: string | null) => {
      writeStored(activeBrandKey(workspace.id), brandId ?? '')
      setSelection((current) => ({ ...current, [workspace.id]: brandId }))
    },
    [workspace.id],
  )

  const value = useMemo(() => {
    const list = brands.data ?? []
    return {
      brands: list,
      active: list.find((b) => b.id === stored) ?? null,
      setActive,
      loaded: brands.data !== undefined,
    }
  }, [brands.data, stored, setActive])

  return <ActiveBrandContext.Provider value={value}>{children}</ActiveBrandContext.Provider>
}

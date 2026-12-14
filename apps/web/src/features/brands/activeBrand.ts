import { createContext, useContext } from 'react'
import type { Brand } from './brandsApi.ts'

export interface ActiveBrandValue {
  brands: Brand[]
  /** null = "All brands". */
  active: Brand | null
  setActive: (brandId: string | null) => void
  /** False until the brand list has loaded once. */
  loaded: boolean
}

export const ActiveBrandContext = createContext<ActiveBrandValue | null>(null)

export const activeBrandKey = (workspaceId: string) => `autocanvas.brand.${workspaceId}`

export function useActiveBrand(): ActiveBrandValue {
  const value = useContext(ActiveBrandContext)
  if (!value) throw new Error('useActiveBrand must be used inside <ActiveBrandProvider>')
  return value
}

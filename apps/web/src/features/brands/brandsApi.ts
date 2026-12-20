import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Brand = components['schemas']['Brand']
export type ProfileVersion = components['schemas']['BrandProfileVersion']
export type ProfileData = components['schemas']['BrandProfileData']

export const brandKeys = {
  list: (workspaceId: string, status: 'active' | 'archived' = 'active') =>
    ['workspaces', workspaceId, 'brands', status] as const,
  detail: (workspaceId: string, brandId: string) =>
    ['workspaces', workspaceId, 'brand', brandId] as const,
  versions: (workspaceId: string, brandId: string) =>
    ['workspaces', workspaceId, 'brand', brandId, 'versions'] as const,
  all: (workspaceId: string) => ['workspaces', workspaceId, 'brands'] as const,
}

export function useBrands(workspaceId: string, status: 'active' | 'archived' = 'active') {
  return useQuery({
    queryKey: brandKeys.list(workspaceId, status),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/brands', {
          params: { path: { workspaceId }, query: { status } },
        }),
      ).data,
  })
}

export function useBrand(workspaceId: string, brandId: string) {
  return useQuery({
    queryKey: brandKeys.detail(workspaceId, brandId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/brands/{brandId}', {
          params: { path: { workspaceId, brandId } },
        }),
      ).data,
  })
}

export function useProfileVersions(workspaceId: string, brandId: string) {
  return useQuery({
    queryKey: brandKeys.versions(workspaceId, brandId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/brands/{brandId}/profile/versions', {
          params: { path: { workspaceId, brandId } },
        }),
      ).data,
  })
}

/** A complete, empty profile document (mirrors BrandProfile::empty on the API). */
export function emptyProfile(): Required<ProfileData> {
  return {
    positioning: '',
    mission: '',
    goals: [],
    audience_summary: '',
    colors: { primary: null, secondary: null, accent: null },
    fonts: { heading: null, body: null },
    location: { country: null, region: null, city: null },
    voice: {
      tone: [],
      guidelines: '',
      preferred_terms: [],
      avoided_terms: [],
      example_phrases: [],
    },
    audiences: [],
    content_pillars: [],
    products: [],
    rules: [],
    competitors: [],
  }
}

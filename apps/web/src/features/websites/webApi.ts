import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type Site = components['schemas']['WebsiteProjectData']
export type SiteDetail = components['schemas']['WebsiteProjectDetail']
export type SitePage = components['schemas']['WebsitePageData']
export type SitePageDetail = components['schemas']['WebsitePageDetail']
export type Section = components['schemas']['WebsiteSection']
export type Seo = components['schemas']['WebsiteSeo']
export type Theme = components['schemas']['WebsiteTheme']
export type Brief = components['schemas']['WebsiteBrief']
export type Finding = components['schemas']['WebsiteFinding']
export type SiteForm = components['schemas']['WebsiteFormData']
export type FormField = components['schemas']['WebsiteFormField']
export type Submission = components['schemas']['WebsiteSubmissionData']
export type Domain = components['schemas']['WebsiteDomainData']
export type Release = components['schemas']['WebsiteReleaseData']
export type SectionType = Section['type']

export const SECTION_TYPES: SectionType[] = [
  'hero',
  'text',
  'features',
  'image',
  'faq',
  'cta',
  'form',
]

export const siteKeys = {
  all: (ws: string) => ['workspaces', ws, 'websites'] as const,
  site: (ws: string, id: string) => ['workspaces', ws, 'websites', id] as const,
  page: (ws: string, site: string, page: string) =>
    ['workspaces', ws, 'websites', site, 'page', page] as const,
  preview: (ws: string, site: string, page: string, revision: string) =>
    ['workspaces', ws, 'websites', site, 'preview', page, revision] as const,
  inspection: (ws: string, site: string, source: string) =>
    ['workspaces', ws, 'websites', site, 'inspection', source] as const,
  releases: (ws: string, site: string) => ['workspaces', ws, 'websites', site, 'releases'] as const,
  submissions: (ws: string, site: string, form: string, status: string) =>
    ['workspaces', ws, 'websites', site, 'submissions', form, status] as const,
}

const path = (workspaceId: string, projectId: string) => ({
  params: { path: { workspaceId, projectId } },
})

export function useSites(ws: string) {
  return useQuery({
    queryKey: siteKeys.all(ws),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites', {
          params: { path: { workspaceId: ws } },
        }),
      ).data,
  })
}

export function useSite(ws: string, id: string) {
  return useQuery({
    queryKey: siteKeys.site(ws, id),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/websites/{projectId}', path(ws, id))).data,
  })
}

export function usePageDetail(ws: string, site: string, page: string | null) {
  return useQuery({
    queryKey: siteKeys.page(ws, site, page ?? ''),
    enabled: page !== null,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}', {
          params: { path: { workspaceId: ws, projectId: site, pageId: page ?? '' } },
        }),
      ).data,
  })
}

export function usePreview(ws: string, site: string, page: string, revision: string) {
  return useQuery({
    queryKey: siteKeys.preview(ws, site, page, revision),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/pages/{pageId}/preview', {
          params: {
            path: { workspaceId: ws, projectId: site, pageId: page },
            query: { revision: revision || undefined },
          },
        }),
      ).data.html,
  })
}

export function useInspection(ws: string, site: string, source: 'draft' | 'release') {
  return useQuery({
    queryKey: siteKeys.inspection(ws, site, source),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/inspection', {
          params: { path: { workspaceId: ws, projectId: site }, query: { source } },
        }),
      ).data,
  })
}

export function useReleases(ws: string, site: string) {
  return useQuery({
    queryKey: siteKeys.releases(ws, site),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/releases', path(ws, site)),
      ).data,
    // Netlify deploys finish in the background.
    refetchInterval: (q) =>
      q.state.data?.releases.some((r) => r.status === 'building' || r.status === 'deploying')
        ? 3000
        : false,
  })
}

export function useSubmissions(ws: string, site: string, form: string, status: string) {
  return useQuery({
    queryKey: siteKeys.submissions(ws, site, form, status),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/websites/{projectId}/forms/{formId}/submissions', {
          params: {
            path: { workspaceId: ws, projectId: site, formId: form },
            query: { status: (status || undefined) as 'new' | undefined },
          },
        }),
      ).data,
  })
}

/** Runs a change and refreshes everything about websites in the workspace. */
export function useSiteAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: siteKeys.all(ws) }),
  })
}

export const pageTone = {
  draft: 'info',
  in_review: 'pending',
  changes_requested: 'warning',
  approved: 'success',
} as const

export const releaseTone = {
  building: 'pending',
  deploying: 'pending',
  ready: 'success',
  failed: 'danger',
} as const

export const findingTone = { error: 'danger', warning: 'warning', info: 'info' } as const

/** A blank section of the given type, with the fields its editor shows. */
export function blankSection(type: SectionType): Section {
  switch (type) {
    case 'hero':
      return { type, heading: '', subheading: '', cta_label: '', cta_href: '', image_id: null }
    case 'text':
      return { type, heading: '', body: '' }
    case 'features':
      return { type, heading: '', items: [{ title: '', body: '' }] }
    case 'image':
      return { type, image_id: null, caption: '' }
    case 'faq':
      return { type, heading: '', items: [{ question: '', answer: '' }] }
    case 'cta':
      return { type, heading: '', body: '', button_label: '', button_href: '' }
    default:
      return { type, heading: '', form_id: null }
  }
}

/** WCAG contrast ratio between two #RRGGBB colours (same formula as the server's check). */
export function contrast(a: string, b: string): number {
  const lum = (hex: string) => {
    const c = [1, 3, 5]
      .map((i) => parseInt(hex.slice(i, i + 2), 16) / 255)
      .map((v) => (v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4))
    return 0.2126 * (c[0] ?? 0) + 0.7152 * (c[1] ?? 0) + 0.0722 * (c[2] ?? 0)
  }
  const [x, y] = [lum(a), lum(b)]
  return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05)
}

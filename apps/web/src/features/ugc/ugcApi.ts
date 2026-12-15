import { useMutation, useQuery, useQueryClient } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'
import { uploadFile } from '../../lib/uploadFile.ts'

export type Campaign = components['schemas']['UgcCampaign']
export type CampaignInput = components['schemas']['UgcCampaignInput']
export type Creator = components['schemas']['UgcCreator']
export type Participant = components['schemas']['UgcParticipant']
export type Licence = components['schemas']['UgcLicence']
export type Milestone = components['schemas']['UgcMilestone']
export type Deliverable = components['schemas']['UgcDeliverableData']
export type UgcFile = components['schemas']['UgcFile']
export type Option = components['schemas']['UgcOption']

export const ugcKeys = {
  all: (ws: string) => ['workspaces', ws, 'ugc'] as const,
  catalog: (ws: string) => ['workspaces', ws, 'ugc', 'catalog'] as const,
  creators: (ws: string) => ['workspaces', ws, 'ugc', 'creators'] as const,
  campaigns: (ws: string) => ['workspaces', ws, 'ugc', 'campaigns'] as const,
  campaign: (ws: string, id: string) => ['workspaces', ws, 'ugc', 'campaign', id] as const,
  deliverables: (ws: string, id: string) => ['workspaces', ws, 'ugc', 'deliverables', id] as const,
  deliverable: (ws: string, id: string) => ['workspaces', ws, 'ugc', 'deliverable', id] as const,
  mine: (ws: string) => ['workspaces', ws, 'ugc', 'mine'] as const,
  myCampaign: (ws: string, id: string) => ['workspaces', ws, 'ugc', 'mine', id] as const,
}

const p = (workspaceId: string) => ({ params: { path: { workspaceId } } })

export function useUgcCatalog(ws: string) {
  return useQuery({
    queryKey: ugcKeys.catalog(ws),
    staleTime: 10 * 60_000,
    queryFn: async () => unwrap(await api.GET('/workspaces/{workspaceId}/ugc/catalog', p(ws))).data,
  })
}

export function useCreators(ws: string, enabled = true) {
  return useQuery({
    queryKey: ugcKeys.creators(ws),
    enabled,
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/ugc/creators', p(ws))).data,
  })
}

export function useCampaigns(ws: string) {
  return useQuery({
    queryKey: ugcKeys.campaigns(ws),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/ugc/campaigns', p(ws))).data,
  })
}

export function useCampaign(ws: string, id: string) {
  return useQuery({
    queryKey: ugcKeys.campaign(ws, id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}', {
          params: { path: { workspaceId: ws, campaignId: id } },
        }),
      ).data,
  })
}

export function useDeliverables(ws: string, campaignId: string) {
  return useQuery({
    queryKey: ugcKeys.deliverables(ws, campaignId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ugc/campaigns/{campaignId}/deliverables', {
          params: { path: { workspaceId: ws, campaignId } },
        }),
      ).data,
    // Files are checked after upload: keep refreshing while any is still being processed.
    refetchInterval: (q) =>
      q.state.data?.some((d) => d.current_revision?.file?.status === 'processing') ? 2000 : false,
  })
}

export function useDeliverable(ws: string, id: string) {
  return useQuery({
    queryKey: ugcKeys.deliverable(ws, id),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ugc/deliverables/{deliverableId}', {
          params: { path: { workspaceId: ws, deliverableId: id } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.current_revision?.file?.status === 'processing' ? 2000 : false,
  })
}

export function useMyCampaigns(ws: string) {
  return useQuery({
    queryKey: ugcKeys.mine(ws),
    queryFn: async () =>
      unwrap(await api.GET('/workspaces/{workspaceId}/ugc/my/campaigns', p(ws))).data,
  })
}

export function useMyCampaign(ws: string, id: string, enabled: boolean) {
  return useQuery({
    queryKey: ugcKeys.myCampaign(ws, id),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ugc/my/campaigns/{campaignId}', {
          params: { path: { workspaceId: ws, campaignId: id } },
        }),
      ).data,
  })
}

/** Runs a UGC mutation, then refreshes all UGC data. */
export function useUgcAction(ws: string) {
  const queryClient = useQueryClient()
  return useMutation<unknown, Error, () => Promise<unknown>>({
    mutationFn: async (run) => run(),
    onSettled: () => queryClient.invalidateQueries({ queryKey: ugcKeys.all(ws) }),
  })
}

/**
 * Uploads a submission (to a campaign) or an evidence file (campaign null): presigned PUT straight
 * to storage, then the API checks the file. Returns the file id.
 */
export async function uploadUgcFile(
  ws: string,
  file: File,
  campaignId: string | null,
  onProgress?: (f: number) => void,
): Promise<string> {
  const body = {
    filename: file.name,
    content_type: file.type || 'application/octet-stream',
    size_bytes: file.size,
  }
  const started = unwrap(
    campaignId
      ? await api.POST('/workspaces/{workspaceId}/ugc/my/campaigns/{campaignId}/uploads', {
          params: { path: { workspaceId: ws, campaignId } },
          body,
        })
      : await api.POST('/workspaces/{workspaceId}/ugc/evidence/uploads', { ...p(ws), body }),
  ).data
  await uploadFile(started.upload.url, file, started.upload.headers, onProgress)
  unwrap(
    await api.POST('/workspaces/{workspaceId}/ugc/files/{fileId}/complete', {
      params: { path: { workspaceId: ws, fileId: started.file.id } },
    }),
  )
  return started.file.id
}

export function money(minor: number | null | undefined, currency: string, locale: string) {
  if (minor === null || minor === undefined) return '—'
  return new Intl.NumberFormat(locale, { style: 'currency', currency }).format(minor / 100)
}

export const campaignTone = { draft: 'info', open: 'success', closed: 'info' } as const
export const deliverableTone = {
  submitted: 'warning',
  changes_requested: 'info',
  approved: 'success',
  rejected: 'danger',
} as const

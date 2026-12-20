import { useQuery } from '@tanstack/react-query'
import type { components } from '@autocanvas/api-client'
import { api, unwrap } from '../../lib/api.ts'

export type AiProvider = components['schemas']['AiProvider']
export type AiGeneration = components['schemas']['AiGeneration']
export type AiGenerationRequest = components['schemas']['AiGenerationRequest']
export type AiImageProvider = components['schemas']['AiImageProvider']
export type AiImageJob = components['schemas']['AiImageJob']
export type AiImageJobRequest = components['schemas']['AiImageJobRequest']

export const aiKeys = {
  providers: (ws: string) => ['workspaces', ws, 'ai', 'providers'] as const,
  generations: (ws: string) => ['workspaces', ws, 'ai', 'generations'] as const,
  imageProviders: (ws: string) => ['workspaces', ws, 'ai', 'image-providers'] as const,
  images: (ws: string) => ['workspaces', ws, 'ai', 'images'] as const,
  credits: (ws: string) => ['workspaces', ws, 'ai', 'credits'] as const,
}

export function useAiImageProviders(workspaceId: string, enabled = true) {
  return useQuery({
    queryKey: aiKeys.imageProviders(workspaceId),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/image-providers', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

/** Polls while any image generation is queued, running, or waiting for thumbnail processing. */
export function useAiImages(workspaceId: string) {
  return useQuery({
    queryKey: aiKeys.images(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/images', {
          params: { path: { workspaceId } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.some(
        (g) => g.status === 'queued' || g.status === 'running' || g.media_status === 'processing',
      )
        ? 2000
        : false,
  })
}

export function useAiProviders(workspaceId: string, enabled = true) {
  return useQuery({
    queryKey: aiKeys.providers(workspaceId),
    enabled,
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/providers', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

/** Polls while any generation is still queued or running. */
export function useAiGenerations(workspaceId: string) {
  return useQuery({
    queryKey: aiKeys.generations(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/generations', {
          params: { path: { workspaceId } },
        }),
      ).data,
    refetchInterval: (q) =>
      q.state.data?.some((g) => g.status === 'queued' || g.status === 'running') ? 2000 : false,
  })
}

export function useAiCredits(workspaceId: string) {
  return useQuery({
    queryKey: aiKeys.credits(workspaceId),
    queryFn: async () =>
      unwrap(
        await api.GET('/workspaces/{workspaceId}/ai/credits', {
          params: { path: { workspaceId } },
        }),
      ).data,
  })
}

import { ExternalLink, Globe, Heart, MessageCircle, Share2, ThumbsUp } from 'lucide-react'
import { cn } from '../../lib/cn.ts'

interface AdPlacementBezelProps {
  provider: string
  placement: string
  aspectRatio: string
  headline: string
  primaryText?: string | null
  disclaimer: string
}

/**
 * Authentic, editorial device/feed preview bezel for ad creative placements.
 * Always visibly badged as an ESTIMATED preview — never claimed to be an official provider render.
 */
export function AdPlacementBezel({
  provider,
  placement,
  aspectRatio,
  headline,
  primaryText,
  disclaimer,
}: AdPlacementBezelProps) {
  const key = `${provider} ${placement}`.toLowerCase()
  const isSearch = key.includes('google') && key.includes('search')
  const isVertical = aspectRatio === '9:16' || key.includes('tiktok') || key.includes('reel')
  const isLinkedIn = key.includes('linkedin')

  return (
    <article className="flex flex-col gap-2.5 rounded-card border border-border bg-surface p-3.5 shadow-card">
      <div className="flex items-center justify-between gap-2">
        <span className="text-xs font-semibold text-fg">{placement}</span>
        <span className="inline-flex items-center gap-1 rounded-full border border-warning/25 bg-warning/10 px-2 py-0.5 font-mono text-[10px] font-medium text-warning">
          Estimated · {aspectRatio}
        </span>
      </div>

      {isSearch ? (
        <div className="rounded-control border border-border bg-canvas p-4">
          <div className="flex items-center gap-1.5 font-mono text-[10px] font-semibold tracking-wide text-fg uppercase">
            <span>Sponsored</span>
            <span aria-hidden className="text-fg-muted">
              ·
            </span>
            <span className="inline-flex items-center gap-1 font-normal normal-case text-fg-muted">
              <Globe aria-hidden className="size-3" />
              example-destination.com
            </span>
          </div>
          <p className="mt-1.5 text-[15px] font-medium text-info">{headline}</p>
          {primaryText && (
            <p className="mt-1 text-xs leading-relaxed text-fg-muted">{primaryText}</p>
          )}
        </div>
      ) : isVertical ? (
        <div className="mx-auto flex w-full max-w-[230px] flex-col justify-between overflow-hidden rounded-[22px] border-[3px] border-fg/85 bg-[#0b0f17] p-3.5 text-[#f8fafc] shadow-lift aspect-[9/16]">
          <div className="flex items-center justify-between">
            <span className="h-1.5 w-10 rounded-full bg-white/25" aria-hidden />
            <span className="font-mono text-[9px] tracking-wider text-white/60 uppercase">
              Ad Preview
            </span>
          </div>
          <div className="studio-grid my-auto flex flex-col items-center justify-center rounded-xl border border-white/10 bg-white/5 px-3 py-8 text-center">
            <span className="mb-2 size-2 rounded-full bg-[#f59e0b]" aria-hidden />
            <p className="text-xs font-medium text-white/80">Creative canvas</p>
            <p className="mt-0.5 font-mono text-[10px] text-white/50">{aspectRatio}</p>
          </div>
          <div className="flex items-end justify-between gap-2">
            <div className="min-w-0 flex-1">
              <p className="truncate text-xs font-semibold text-white">@brand</p>
              <p className="mt-0.5 line-clamp-2 text-[11px] leading-snug text-white/80">
                {primaryText || headline}
              </p>
            </div>
            <div aria-hidden className="flex shrink-0 flex-col items-center gap-2.5 text-white/75">
              <Heart className="size-4" />
              <MessageCircle className="size-4" />
              <Share2 className="size-4" />
            </div>
          </div>
        </div>
      ) : (
        <div className="overflow-hidden rounded-control border border-border bg-canvas">
          <div className="flex items-center gap-2.5 px-3 py-2.5">
            <span
              aria-hidden
              className={cn(
                'flex size-7 items-center justify-center rounded-full text-[11px] font-bold',
                isLinkedIn ? 'bg-info/15 text-info' : 'bg-accent-soft text-accent',
              )}
            >
              B
            </span>
            <div className="min-w-0">
              <p className="truncate text-xs font-semibold text-fg">Brand Account</p>
              <p className="font-mono text-[10px] text-fg-muted">Sponsored</p>
            </div>
          </div>
          {primaryText && (
            <p className="px-3 pb-2.5 text-xs leading-relaxed text-fg">{primaryText}</p>
          )}
          <div className="studio-grid flex h-36 items-center justify-center border-y border-border bg-surface-muted/50">
            <div className="text-center">
              <span className="mx-auto mb-1.5 block size-2 rounded-full bg-accent-anchor" />
              <span className="font-mono text-[10px] text-fg-muted">
                Asset frame ({aspectRatio})
              </span>
            </div>
          </div>
          <div className="flex items-center justify-between gap-3 bg-surface px-3 py-2.5">
            <p className="min-w-0 truncate text-xs font-semibold text-fg">{headline}</p>
            <span className="inline-flex shrink-0 items-center gap-1 rounded-md border border-border bg-surface-muted px-2 py-1 text-[11px] font-medium text-fg">
              Learn more
              <ExternalLink aria-hidden className="size-3" />
            </span>
          </div>
          <div
            aria-hidden
            className="flex items-center gap-5 border-t border-border/70 px-3 py-2 text-[11px] text-fg-muted"
          >
            <span className="inline-flex items-center gap-1">
              <ThumbsUp className="size-3" /> Like
            </span>
            <span className="inline-flex items-center gap-1">
              <MessageCircle className="size-3" /> Comment
            </span>
            <span className="inline-flex items-center gap-1">
              <Share2 className="size-3" /> Share
            </span>
          </div>
        </div>
      )}

      <p className="text-[11px] leading-snug text-fg-muted">{disclaimer}</p>
    </article>
  )
}
